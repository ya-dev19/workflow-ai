<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\User;
use App\Models\WorkReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProductionWriteProtectionTest extends TestCase
{
    use RefreshDatabase;

    private User $developmentUser;

    private string $originalEnvironment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalEnvironment = app()->environment();
        $this->developmentUser = User::factory()->create([
            'email' => 'test@example.com',
        ]);
    }

    protected function tearDown(): void
    {
        app()->instance('env', $this->originalEnvironment);

        parent::tearDown();
    }

    public function test_local_environment_keeps_task_and_report_creation_available(): void
    {
        app()->instance('env', 'local');

        $taskResponse = $this->postJson('/api/tasks', [
            'title' => '開発環境のタスク',
            'status' => 'pending',
            'priority' => 'medium',
        ])->assertCreated();

        $this->postJson('/api/reports', [
            'task_id' => $taskResponse->json('data.id'),
            'content' => '開発環境の作業報告',
            'work_date' => '2026-12-17',
        ])->assertCreated();

        $this->assertDatabaseCount('tasks', 1);
        $this->assertDatabaseCount('work_reports', 1);
    }

    public function test_production_environment_rejects_all_unauthenticated_write_routes(): void
    {
        $task = Task::create([
            'user_id' => $this->developmentUser->id,
            'title' => '既存タスク',
            'status' => 'pending',
            'priority' => 'medium',
        ]);
        $report = WorkReport::create([
            'user_id' => $this->developmentUser->id,
            'task_id' => $task->id,
            'content' => '既存作業報告',
            'work_date' => '2026-12-17',
        ]);

        $writeRequests = [
            ['POST', '/api/tasks', ['title' => '追加タスク', 'status' => 'pending', 'priority' => 'low']],
            ['PUT', "/api/tasks/{$task->id}", ['title' => '更新タスク']],
            ['PATCH', "/api/tasks/{$task->id}", ['title' => '部分更新タスク']],
            ['PATCH', "/api/tasks/{$task->id}/status", ['status' => 'completed']],
            ['DELETE', "/api/tasks/{$task->id}", []],
            ['POST', '/api/reports', ['content' => '追加報告', 'work_date' => '2026-12-17']],
            ['PUT', "/api/reports/{$report->id}", ['content' => '更新報告', 'work_date' => '2026-12-17']],
            ['PATCH', "/api/reports/{$report->id}", ['content' => '部分更新報告']],
            ['DELETE', "/api/reports/{$report->id}", []],
            ['POST', "/api/reports/{$report->id}/analyze", []],
        ];

        app()->instance('env', 'production');

        foreach ($writeRequests as [$method, $uri, $payload]) {
            $this->json($method, $uri, $payload)
                ->assertUnauthorized()
                ->assertJsonPath('message', '公開デモではデータの変更や保存を実行できません。');
        }

        $this->assertDatabaseCount('tasks', 1);
        $this->assertDatabaseCount('work_reports', 1);
        $this->assertDatabaseCount('report_ai_results', 0);
        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'title' => '既存タスク', 'status' => 'pending']);
        $this->assertDatabaseHas('work_reports', ['id' => $report->id, 'content' => '既存作業報告']);
    }

    public function test_production_environment_keeps_existing_read_routes_available(): void
    {
        $task = Task::create([
            'user_id' => $this->developmentUser->id,
            'title' => '読み取り対象タスク',
            'status' => 'pending',
            'priority' => 'medium',
        ]);
        $report = WorkReport::create([
            'user_id' => $this->developmentUser->id,
            'task_id' => $task->id,
            'content' => '読み取り対象報告',
            'work_date' => '2026-12-17',
        ]);

        app()->instance('env', 'production');

        $this->getJson('/api/tasks')->assertOk();
        $this->getJson("/api/tasks/{$task->id}")->assertOk();
        $this->getJson('/api/reports')->assertOk();
        $this->getJson("/api/reports/{$report->id}")->assertOk();
        $this->getJson("/api/reports/{$report->id}/ai-results")->assertOk();
        $this->getJson('/api/dashboard')->assertOk();
    }

    public function test_demo_mode_rejects_database_writes_for_anonymous_and_authenticated_requests(): void
    {
        $task = Task::create([
            'user_id' => $this->developmentUser->id,
            'title' => 'デモ中も保持するタスク',
            'status' => 'pending',
            'priority' => 'medium',
        ]);
        $report = WorkReport::create([
            'user_id' => $this->developmentUser->id,
            'task_id' => $task->id,
            'content' => 'デモ中も保持する作業報告',
            'work_date' => '2026-12-17',
        ]);

        app()->instance('env', 'local');
        config(['app.demo_mode' => true]);

        $writeRequests = [
            ['POST', '/api/tasks', ['title' => '追加タスク', 'status' => 'pending', 'priority' => 'low']],
            ['PUT', "/api/tasks/{$task->id}", ['title' => '更新タスク']],
            ['PATCH', "/api/tasks/{$task->id}", ['title' => '部分更新タスク']],
            ['PATCH', "/api/tasks/{$task->id}/status", ['status' => 'completed']],
            ['DELETE', "/api/tasks/{$task->id}", []],
            ['POST', '/api/reports', ['content' => '追加報告', 'work_date' => '2026-12-17']],
            ['PUT', "/api/reports/{$report->id}", ['content' => '更新報告', 'work_date' => '2026-12-17']],
            ['PATCH', "/api/reports/{$report->id}", ['content' => '部分更新報告']],
            ['DELETE', "/api/reports/{$report->id}", []],
            ['POST', "/api/reports/{$report->id}/analyze", []],
        ];

        foreach ($writeRequests as [$method, $uri, $payload]) {
            $this->json($method, $uri, $payload)
                ->assertForbidden()
                ->assertJsonPath('message', '公開デモモードではデータの変更や保存はできません。');
        }

        $this->actingAs($this->developmentUser)
            ->postJson('/api/tasks', [
                'title' => '認証済みでも拒否するタスク',
                'status' => 'pending',
                'priority' => 'low',
            ], ['X-App-Demo-Mode' => 'false'])
            ->assertForbidden();

        $this->assertDatabaseCount('tasks', 1);
        $this->assertDatabaseCount('work_reports', 1);
        $this->assertDatabaseCount('report_ai_results', 0);
        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'title' => 'デモ中も保持するタスク', 'status' => 'pending']);
        $this->assertDatabaseHas('work_reports', ['id' => $report->id, 'content' => 'デモ中も保持する作業報告']);
    }

    public function test_demo_mode_keeps_get_routes_available(): void
    {
        $task = Task::create([
            'user_id' => $this->developmentUser->id,
            'title' => 'デモ閲覧用タスク',
            'status' => 'pending',
            'priority' => 'medium',
        ]);
        $report = WorkReport::create([
            'user_id' => $this->developmentUser->id,
            'task_id' => $task->id,
            'content' => 'デモ閲覧用作業報告',
            'work_date' => '2026-12-17',
        ]);
        app()->instance('env', 'local');
        config(['app.demo_mode' => true]);

        $this->getJson('/api/tasks')->assertOk();
        $this->getJson("/api/tasks/{$task->id}")->assertOk();
        $this->getJson('/api/reports')->assertOk();
        $this->getJson("/api/reports/{$report->id}")->assertOk();
        $this->getJson("/api/reports/{$report->id}/ai-results")->assertOk();
        $this->getJson('/api/dashboard')->assertOk();
    }

    public function test_demo_mode_rejects_legacy_ai_routes_and_keeps_demo_ai_routes_available(): void
    {
        app()->instance('env', 'local');
        config([
            'app.demo_mode' => true,
            'services.gemini.api_key' => 'mocked-for-http-test',
            'services.gemini.model' => 'test-model',
            'services.gemini.base_url' => 'https://gemini.test/v1beta',
        ]);

        $this->postJson('/api/insights/weekly')->assertForbidden();
        $this->postJson('/api/weekly-reports/generate')->assertForbidden();
        $this->postJson('/api/reports/999/analyze')->assertForbidden();
        Http::assertNothingSent();

        $weekDate = now('Asia/Tokyo')->startOfWeek()->toDateString();
        Http::fakeSequence('gemini.test/*')
            ->push($this->geminiEnvelope([
                'summary' => '作業報告を確認しました。',
                'issues' => [],
                'improvement_suggestions' => [],
            ]))
            ->push($this->geminiEnvelope([
                'weekly_summary' => '今週の状況をまとめました。',
                'problem_trends' => [],
                'recurring_issues' => [],
                'bottlenecks' => [],
                'improvement_priorities' => [],
                'overall_suggestions' => [],
            ]))
            ->push($this->geminiEnvelope([
                'weekly_summary' => '今週の実績をまとめました。',
                'accomplishments' => [],
                'challenges' => [],
                'next_week_focus' => [],
            ]));

        $this->postJson('/api/demo/reports/analyze', ['content' => 'デモ用の作業報告です。'])
            ->assertOk()
            ->assertJsonPath('data.summary', '作業報告を確認しました。');
        $this->postJson('/api/demo/insights/weekly', [
            'reports' => [['content' => '今週の作業報告です。', 'work_date' => $weekDate]],
        ])->assertOk()->assertJsonPath('data.weekly_summary', '今週の状況をまとめました。');
        $this->postJson('/api/demo/weekly-reports/generate', [
            'reports' => [['content' => '今週の作業報告です。', 'work_date' => $weekDate]],
            'tasks' => [],
        ])->assertOk()->assertJsonPath('data.weekly_summary', '今週の実績をまとめました。');

        Http::assertSentCount(3);
        $this->assertDatabaseCount('tasks', 0);
        $this->assertDatabaseCount('work_reports', 0);
        $this->assertDatabaseCount('report_ai_results', 0);
    }

    /** @param array<string, mixed> $result
     *  @return array{candidates: list<array{content: array{parts: list<array{text: string}>}}>}
     */
    private function geminiEnvelope(array $result): array
    {
        return [
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    ]],
                ],
            ]],
        ];
    }
}
