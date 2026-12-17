<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\User;
use App\Models\WorkReport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DemoWorkspaceApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.demo_mode' => true,
            'services.gemini.api_key' => 'mocked-for-http-test',
            'services.gemini.model' => 'test-model',
            'services.gemini.base_url' => 'https://gemini.test/v1beta',
        ]);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_snapshot_shifts_only_sample_data_without_changing_the_database(): void
    {
        [$task, $report] = $this->createSample();
        $other = User::factory()->create();
        Task::create(['user_id' => $other->id, 'title' => '非公開', 'status' => 'pending', 'priority' => 'low']);
        $before = [DB::table('tasks')->orderBy('id')->get()->toJson(), DB::table('work_reports')->orderBy('id')->get()->toJson()];

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-06 12:00:00', 'Asia/Tokyo'));
        $response = $this->getJson('/api/demo/bootstrap')->assertOk()
            ->assertJsonPath('mode', 'demo')
            ->assertJsonCount(1, 'data.tasks')
            ->assertJsonCount(2, 'data.reports')
            ->assertJsonPath('data.tasks.0.id', $task->id)
            ->assertJsonPath('data.tasks.0.due_date', '2027-01-09')
            ->assertJsonPath('data.reports.0.id', $report->id)
            ->assertJsonPath('data.reports.0.work_date', '2027-01-04')
            ->assertJsonPath('data.reports.1.work_date', '2027-01-06')
            ->assertJsonPath('data.dashboard.statistics.total_tasks', 1);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame($before, [DB::table('tasks')->orderBy('id')->get()->toJson(), DB::table('work_reports')->orderBy('id')->get()->toJson()]);
    }

    public function test_week_boundaries_and_date_intervals_across_months_and_years(): void
    {
        $this->createSample();
        foreach ([
            ['2026-12-27 14:59:59', '2026-12-21', '2026-12-27', '2026-12-26'],
            ['2026-12-27 15:00:00', '2026-12-28', '2026-12-28', '2027-01-02'],
            ['2027-02-02 03:00:00', '2027-02-01', '2027-02-02', '2027-02-06'],
        ] as [$utc, $first, $last, $due]) {
            CarbonImmutable::setTestNow(CarbonImmutable::parse($utc, 'UTC'));
            $this->getJson('/api/demo/bootstrap')->assertOk()
                ->assertJsonPath('data.reports.0.work_date', $first)
                ->assertJsonPath('data.reports.1.work_date', $last)
                ->assertJsonPath('data.tasks.0.due_date', $due);
        }
    }

    public function test_adjusted_snapshot_can_be_used_for_both_weekly_apis(): void
    {
        $this->createSample();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-06 12:00:00', 'Asia/Tokyo'));
        $data = $this->getJson('/api/demo/bootstrap')->assertOk()->json('data');
        Http::fake(['gemini.test/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode([
            'weekly_summary' => '今週の要約', 'problem_trends' => [], 'recurring_issues' => [],
            'bottlenecks' => [], 'improvement_priorities' => [], 'overall_suggestions' => [],
            'accomplishments' => [], 'challenges' => [], 'next_week_focus' => [],
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]]]]]])]);
        $reports = array_map(fn ($r) => array_intersect_key($r, array_flip(['content', 'work_date', 'task_title'])), $data['reports']);
        $tasks = array_map(fn ($t) => array_intersect_key($t, array_flip(['title', 'description', 'status', 'priority', 'due_date', 'created_at'])), $data['tasks']);
        $insightTasks = array_map(fn ($t) => array_diff_key($t, ['created_at' => true]), $tasks);
        $this->postJson('/api/demo/insights/weekly', ['reports' => $reports, 'tasks' => $insightTasks])
            ->assertOk()->assertJsonPath('data.analyzed_report_count', 2);
        $this->postJson('/api/demo/weekly-reports/generate', ['reports' => $reports, 'tasks' => $tasks])
            ->assertOk()->assertJsonPath('data.metrics.work_report_count', 2)
            ->assertJsonPath('data.metrics.tasks_created_count', 1);
        Http::assertSentCount(2);
    }

    public function test_normal_mode_keeps_original_dates_and_demo_mode_requires_sample_user(): void
    {
        $this->getJson('/api/demo/bootstrap')->assertStatus(503);
        [, $report] = $this->createSample();
        config(['app.demo_mode' => false]);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-06 12:00:00', 'Asia/Tokyo'));
        $this->getJson('/api/demo/bootstrap')->assertOk()->assertExactJson(['mode' => 'normal']);
        $this->getJson('/api/reports')->assertOk()->assertJsonFragment([
            'id' => $report->id, 'work_date' => '2025-12-29',
        ]);
    }

    private function createSample(): array
    {
        $user = User::factory()->create(['email' => 'test@example.com']);
        $task = Task::create(['user_id' => $user->id, 'title' => 'API実装', 'status' => 'completed', 'priority' => 'high', 'due_date' => '2026-01-03']);
        $task->forceFill(['created_at' => '2025-12-29 01:00:00', 'updated_at' => '2025-12-29 02:00:00'])->save();
        $report = WorkReport::create(['user_id' => $user->id, 'task_id' => $task->id, 'content' => '設計を確認しました。', 'work_date' => '2025-12-29']);
        $report->forceFill(['created_at' => '2025-12-29 01:00:00', 'updated_at' => '2025-12-29 02:00:00'])->save();
        WorkReport::create(['user_id' => $user->id, 'task_id' => $task->id, 'content' => 'テストを確認しました。', 'work_date' => '2026-01-04']);

        return [$task, $report];
    }
}
