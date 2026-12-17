<?php

namespace App\Http\Controllers;

use App\Models\ReportAiResult;
use App\Models\Task;
use App\Models\WorkReport;
use App\Services\TaskOwnerResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class DashboardController extends Controller
{
    public function __construct(private readonly TaskOwnerResolver $ownerResolver) {}

    public function __invoke(Request $request): JsonResponse
    {
        $owner = $this->ownerResolver->resolve($request);

        $tasks = $owner->tasks();

        $counts = (clone $tasks)
            ->selectRaw(
                'COUNT(*) AS total_tasks,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS in_progress,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS completed,
                SUM(CASE WHEN due_date < ? AND status != ? THEN 1 ELSE 0 END) AS overdue',
                ['in_progress', 'completed', today()->toDateString(), 'completed'],
            )
            ->first();

        $recentTasks = (clone $tasks)
            ->select(['id', 'title', 'description', 'status', 'priority', 'due_date', 'created_at'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (Task $task): array => [
                'title' => $task->title,
                'description' => $task->description,
                'status' => $task->status,
                'priority' => $task->priority,
                'due_date' => $task->due_date?->toDateString(),
            ]);

        $recentWorkReports = $owner->workReports()
            ->with(['task' => fn ($query) => $query->select('id', 'user_id', 'title')->where('user_id', $owner->id)])
            ->select(['id', 'task_id', 'content', 'work_date', 'created_at'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (WorkReport $report): array => [
                'title' => Str::limit(Str::squish($report->content), 60),
                'content' => $report->content,
                'work_date' => $report->work_date->toDateString(),
                'task_title' => $report->task?->title,
            ]);

        $aiInsights = ReportAiResult::query()
            ->whereHas(
                'workReport',
                fn (Builder $reportQuery) => $reportQuery->where('user_id', $owner->id),
            )
            ->select(['summary', 'issues', 'improvement_suggestions', 'created_at', 'id'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (ReportAiResult $result): array => [
                'summary' => $result->summary,
                'issues' => $result->issues,
                'improvement_suggestions' => $result->improvement_suggestions,
            ]);

        return response()->json([
            'statistics' => [
                'total_tasks' => (int) $counts->total_tasks,
                'in_progress' => (int) $counts->in_progress,
                'completed' => (int) $counts->completed,
                'overdue' => (int) $counts->overdue,
            ],
            'recent_tasks' => $recentTasks,
            'recent_work_reports' => $recentWorkReports,
            'ai_insights' => $aiInsights,
        ]);
    }
}
