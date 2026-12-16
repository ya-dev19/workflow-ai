<?php

namespace Tests\Feature;

use App\Models\ReportAiResult;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkReportApiTest extends TestCase
{
    use RefreshDatabase;

    private User $developmentUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->developmentUser = User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);
    }

    public function test_it_lists_owned_reports_in_work_date_order_with_task_and_date_filters(): void
    {
        $task = $this->createTask('対象タスク');
        $older = $this->createReport(['content' => '古い報告', 'work_date' => '2026-12-10', 'task_id' => $task->id]);
        $newer = $this->createReport(['content' => '新しい報告', 'work_date' => '2026-12-15', 'task_id' => $task->id]);
        $this->createReport(['content' => '期間外の報告', 'work_date' => '2026-12-20']);
        $this->createReport([
            'user_id' => User::factory()->create()->id,
            'content' => '他ユーザーの報告',
            'work_date' => '2026-12-15',
        ]);

        $this->getJson("/api/reports?task_id={$task->id}&work_date_from=2026-12-01&work_date_to=2026-12-16")
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'content', 'work_date', 'task_id', 'task_title', 'created_at', 'updated_at']]])
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.0.task_title', '対象タスク')
            ->assertJsonPath('data.1.id', $older->id);

        $this->getJson('/api/reports?work_date_to=2026-12-16')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_it_creates_a_report_for_the_development_user_and_ignores_client_user_id(): void
    {
        $task = $this->createTask('作業対象');
        $otherUser = User::factory()->create();

        $this->postJson('/api/reports', [
            'user_id' => $otherUser->id,
            'task_id' => $task->id,
            'content' => '午前中に見積書を作成しました。',
            'work_date' => '2026-12-16',
        ])->assertCreated()
            ->assertJsonPath('data.content', '午前中に見積書を作成しました。')
            ->assertJsonPath('data.work_date', '2026-12-16')
            ->assertJsonPath('data.task_id', $task->id)
            ->assertJsonPath('data.task_title', '作業対象');

        $this->assertDatabaseHas('work_reports', [
            'user_id' => $this->developmentUser->id,
            'task_id' => $task->id,
            'content' => '午前中に見積書を作成しました。',
        ]);
    }

    public function test_it_creates_a_report_without_a_related_task(): void
    {
        $this->postJson('/api/reports', [
            'content' => '関連タスクなしの作業報告',
            'work_date' => '2026-12-16',
        ])->assertCreated()
            ->assertJsonPath('data.task_id', null)
            ->assertJsonPath('data.task_title', null);
    }

    public function test_it_shows_an_owned_report(): void
    {
        $report = $this->createReport();

        $this->getJson("/api/reports/{$report->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $report->id)
            ->assertJsonPath('data.content', $report->content);
    }

    public function test_it_replaces_report_fields(): void
    {
        $task = $this->createTask('更新先タスク');
        $report = $this->createReport(['task_id' => null]);

        $this->putJson("/api/reports/{$report->id}", [
            'content' => '更新された作業内容',
            'work_date' => '2026-12-17',
            'task_id' => $task->id,
        ])->assertOk()
            ->assertJsonPath('data.content', '更新された作業内容')
            ->assertJsonPath('data.work_date', '2026-12-17')
            ->assertJsonPath('data.task_id', $task->id)
            ->assertJsonPath('data.task_title', '更新先タスク');
    }

    public function test_it_partially_updates_a_report(): void
    {
        $report = $this->createReport(['content' => '変更前の作業内容', 'work_date' => '2026-12-10']);

        $this->patchJson("/api/reports/{$report->id}", ['content' => '変更後の作業内容'])
            ->assertOk()
            ->assertJsonPath('data.content', '変更後の作業内容')
            ->assertJsonPath('data.work_date', '2026-12-10');
    }

    public function test_it_deletes_a_report_and_its_existing_ai_results(): void
    {
        $report = $this->createReport();
        $aiResult = ReportAiResult::create([
            'work_report_id' => $report->id,
            'summary' => '保存済みの要約',
        ]);

        $this->deleteJson("/api/reports/{$report->id}")->assertNoContent();

        $this->assertDatabaseMissing('work_reports', ['id' => $report->id]);
        $this->assertDatabaseMissing('report_ai_results', ['id' => $aiResult->id]);
    }

    public function test_it_rejects_invalid_content_and_work_dates(): void
    {
        $this->postJson('/api/reports', [
            'content' => '',
            'work_date' => '2026-2-3',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['content', 'work_date']);

        $this->patchJson('/api/reports/1', ['work_date' => 'not-a-date'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['work_date']);
    }

    public function test_it_rejects_nonexistent_and_other_users_tasks(): void
    {
        $this->postJson('/api/reports', [
            'content' => '報告内容',
            'work_date' => '2026-12-16',
            'task_id' => 99999,
        ])->assertUnprocessable()->assertJsonValidationErrors(['task_id']);

        $otherUser = User::factory()->create();
        $otherTask = Task::create([
            'user_id' => $otherUser->id,
            'title' => '他人のタスク',
            'status' => 'pending',
            'priority' => 'medium',
        ]);

        $this->postJson('/api/reports', [
            'content' => '他人のタスクを指定した報告',
            'work_date' => '2026-12-16',
            'task_id' => $otherTask->id,
        ])->assertNotFound();

        $this->assertDatabaseMissing('work_reports', ['content' => '他人のタスクを指定した報告']);
    }

    public function test_it_denies_access_to_another_users_report(): void
    {
        $otherUser = User::factory()->create();
        $report = WorkReport::create([
            'user_id' => $otherUser->id,
            'content' => '非公開の作業報告',
            'work_date' => '2026-12-16',
        ]);

        $this->getJson('/api/reports')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/reports/{$report->id}")->assertNotFound();
        $this->putJson("/api/reports/{$report->id}", ['content' => '変更を試行'])->assertNotFound();
        $this->patchJson("/api/reports/{$report->id}", ['content' => '変更を試行'])->assertNotFound();
        $this->deleteJson("/api/reports/{$report->id}")->assertNotFound();

        $this->assertDatabaseHas('work_reports', ['id' => $report->id, 'content' => '非公開の作業報告']);
    }

    public function test_it_returns_a_clear_error_when_the_development_user_is_missing(): void
    {
        $this->developmentUser->delete();

        $this->getJson('/api/reports')
            ->assertStatus(503)
            ->assertJsonPath('message', '開発用ユーザーが見つかりません。データベースをSeederで初期化してください。');
    }

    private function createTask(string $title): Task
    {
        return Task::create([
            'user_id' => $this->developmentUser->id,
            'title' => $title,
            'status' => 'pending',
            'priority' => 'medium',
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function createReport(array $attributes = []): WorkReport
    {
        return WorkReport::create(array_merge([
            'user_id' => $this->developmentUser->id,
            'content' => '作業報告の内容',
            'work_date' => '2026-12-16',
            'task_id' => null,
        ], $attributes));
    }
}
