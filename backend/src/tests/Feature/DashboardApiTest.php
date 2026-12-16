<?php

namespace Tests\Feature;

use App\Models\ReportAiResult;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_returns_task_statistics_recent_records_and_latest_ai_insights(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 16)->startOfDay());

        $user = User::factory()->create(['email' => 'test@example.com']);

        $task = Task::create([
            'user_id' => $user->id,
            'title' => '期限超過のタスク',
            'description' => '説明',
            'status' => 'in_progress',
            'priority' => 'high',
            'due_date' => '2026-12-15',
        ]);
        Task::create([
            'user_id' => $user->id,
            'title' => '完了済みタスク',
            'status' => 'completed',
            'priority' => 'low',
            'due_date' => '2026-12-15',
        ]);

        $report = WorkReport::create([
            'user_id' => $user->id,
            'task_id' => $task->id,
            'content' => '本日の進捗を報告します。必要な作業はすべて完了しました。',
            'work_date' => '2026-12-16',
        ]);

        ReportAiResult::create([
            'work_report_id' => $report->id,
            'summary' => '古い要約',
            'issues' => ['古い問題点'],
            'improvement_suggestions' => ['古い提案'],
        ])->forceFill(['created_at' => now()->subDay()])->save();

        ReportAiResult::create([
            'work_report_id' => $report->id,
            'summary' => '最新の要約',
            'issues' => ['確認待ちが発生'],
            'improvement_suggestions' => ['確認手順をまとめる'],
        ]);

        $otherUser = User::factory()->create();
        $otherTask = Task::create([
            'user_id' => $otherUser->id,
            'title' => '他ユーザーのタスク',
            'status' => 'pending',
            'priority' => 'medium',
        ]);
        $otherReport = WorkReport::create([
            'user_id' => $otherUser->id,
            'task_id' => $otherTask->id,
            'content' => '他ユーザーの作業報告',
            'work_date' => '2026-12-16',
        ]);
        ReportAiResult::create([
            'work_report_id' => $otherReport->id,
            'summary' => '他ユーザーのAI要約',
            'issues' => ['非公開の問題'],
            'improvement_suggestions' => ['非公開の提案'],
        ]);

        $response = $this->getJson('/api/dashboard');

        $response->assertOk()
            ->assertJsonPath('statistics.total_tasks', 2)
            ->assertJsonPath('statistics.in_progress', 1)
            ->assertJsonPath('statistics.completed', 1)
            ->assertJsonPath('statistics.overdue', 1)
            ->assertJsonPath('recent_tasks.0.title', '完了済みタスク')
            ->assertJsonPath('recent_tasks.0.due_date', '2026-12-15')
            ->assertJsonPath('recent_tasks.0.status', 'completed')
            ->assertJsonPath('recent_work_reports.0.title', '本日の進捗を報告します。必要な作業はすべて完了しました。')
            ->assertJsonPath('recent_work_reports.0.task_title', '期限超過のタスク')
            ->assertJsonPath('recent_work_reports.0.work_date', '2026-12-16')
            ->assertJsonCount(2, 'ai_insights')
            ->assertJsonPath('ai_insights.0.summary', '最新の要約')
            ->assertJsonPath('ai_insights.0.issues.0', '確認待ちが発生')
            ->assertJsonPath('ai_insights.0.improvement_suggestions.0', '確認手順をまとめる');
    }

    public function test_dashboard_limits_recent_records_and_returns_empty_ai_insights_when_none_exist(): void
    {
        $user = User::factory()->create(['email' => 'test@example.com']);

        foreach (range(1, 6) as $number) {
            Task::create([
                'user_id' => $user->id,
                'title' => "タスク {$number}",
                'status' => 'pending',
                'priority' => 'medium',
            ]);

            WorkReport::create([
                'user_id' => $user->id,
                'content' => "作業報告 {$number}",
                'work_date' => '2026-12-16',
            ]);
        }

        $response = $this->getJson('/api/dashboard');

        $response->assertOk()
            ->assertJsonCount(5, 'recent_tasks')
            ->assertJsonCount(5, 'recent_work_reports')
            ->assertJsonStructure([
                'statistics' => ['total_tasks', 'in_progress', 'completed', 'overdue'],
                'recent_tasks' => [['title', 'description', 'status', 'priority', 'due_date']],
                'recent_work_reports' => [['title', 'content', 'work_date', 'task_title']],
                'ai_insights' => [],
            ])
            ->assertJsonPath('ai_insights', []);
    }
}
