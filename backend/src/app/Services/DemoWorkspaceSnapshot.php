<?php

namespace App\Services;

use App\Models\ReportAiResult;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkReport;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class DemoWorkspaceSnapshot
{
    private const TIMEZONE = 'Asia/Tokyo';

    public function get(): array
    {
        // 公開用の固定ユーザーだけを読み、認証状態や入力された ID は使用しない。
        $owner = User::query()->where('email', 'test@example.com')->first();
        if (! $owner) {
            throw new HttpException(503, 'デモ用のサンプルデータを読み込めませんでした。');
        }

        $now = CarbonImmutable::now(self::TIMEZONE);
        $sourceReports = $owner->workReports()->orderBy('work_date')->orderBy('id')->get();
        $sourceTasks = $owner->tasks()->orderBy('id')->get();
        $sourceWeek = $sourceReports->first()?->work_date;
        $days = $sourceWeek === null ? 0 : (int) CarbonImmutable::parse($sourceWeek->toDateString(), self::TIMEZONE)
            ->startOfWeek(Carbon::MONDAY)
            ->diffInDays($now->startOfWeek(Carbon::MONDAY)->startOfDay(), false);

        $tasks = $sourceTasks->map(fn (Task $task): array => [
            'id' => $task->id,
            'user_id' => $task->user_id,
            'title' => $task->title,
            'description' => $task->description,
            'status' => $task->status,
            'priority' => $task->priority,
            'due_date' => $task->due_date ? $this->shiftDate($task->due_date->toDateString(), $days) : null,
            'created_at' => $this->shiftTimestamp($task->created_at, $days, $now),
            'updated_at' => $this->shiftTimestamp($task->updated_at, $days, $now),
        ])->all();
        $taskTitles = collect($tasks)->pluck('title', 'id');

        $reports = $sourceReports->map(function (WorkReport $report) use ($days, $now, $taskTitles): array {
            $date = $this->shiftDate($report->work_date->toDateString(), $days);
            // 未来に当たる報告は今日にまとめ、報告日が登録日時より後にならないようにする。
            $date = min($date, $now->toDateString());
            $created = $this->shiftTimestamp($report->created_at, $days, $now);
            $updated = $this->shiftTimestamp($report->updated_at, $days, $now);
            $dayStart = CarbonImmutable::parse($date, self::TIMEZONE)->startOfDay()->utc()->toISOString();
            $created = max($created, $dayStart);

            return [
                'id' => $report->id,
                'content' => $report->content,
                'work_date' => $date,
                'task_id' => $taskTitles->has($report->task_id) ? $report->task_id : null,
                'task_title' => $taskTitles->get($report->task_id),
                'created_at' => $created,
                'updated_at' => max($updated, $created),
            ];
        })->all();

        $recentTasks = collect($tasks)->sortByDesc(fn (array $task) => [$task['created_at'], $task['id']])->take(5)->map(fn (array $task): array => [
            'title' => $task['title'], 'description' => $task['description'], 'status' => $task['status'],
            'priority' => $task['priority'], 'due_date' => $task['due_date'],
        ])->values();
        $recentReports = collect($reports)->sortByDesc(fn (array $report) => [$report['created_at'], $report['id']])->take(5)->map(fn (array $report): array => [
            'title' => Str::limit(Str::squish($report['content']), 60),
            'content' => $report['content'], 'work_date' => $report['work_date'], 'task_title' => $report['task_title'],
        ])->values();

        $insights = ReportAiResult::query()
            ->whereHas('workReport', fn (Builder $query) => $query->where('user_id', $owner->id))
            ->orderByDesc('created_at')->orderByDesc('id')->limit(5)->get()
            ->map(fn (ReportAiResult $result): array => [
                'summary' => $result->summary, 'issues' => $result->issues,
                'improvement_suggestions' => $result->improvement_suggestions,
            ]);

        return [
            'tasks' => $tasks,
            'reports' => $reports,
            'dashboard' => [
                'statistics' => [
                    'total_tasks' => count($tasks),
                    'in_progress' => collect($tasks)->where('status', 'in_progress')->count(),
                    'completed' => collect($tasks)->where('status', 'completed')->count(),
                    'overdue' => collect($tasks)->filter(fn (array $task): bool => $task['due_date'] !== null
                        && $task['due_date'] < $now->toDateString() && $task['status'] !== 'completed')->count(),
                ],
                'recent_tasks' => $recentTasks,
                'recent_work_reports' => $recentReports,
                'ai_insights' => $insights,
            ],
        ];
    }

    private function shiftDate(string $date, int $days): string
    {
        return CarbonImmutable::parse($date, self::TIMEZONE)->addDays($days)->toDateString();
    }

    private function shiftTimestamp(?DateTimeInterface $date, int $days, CarbonImmutable $now): ?string
    {
        if ($date === null) {
            return null;
        }

        $shifted = CarbonImmutable::instance($date)->setTimezone(self::TIMEZONE)->addDays($days);

        return ($shifted > $now ? $now : $shifted)->utc()->toISOString();
    }
}
