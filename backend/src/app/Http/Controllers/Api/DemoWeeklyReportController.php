<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\GeminiWeeklyReportGenerator;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use LengthException;
use LogicException;
use RuntimeException;
use UnexpectedValueException;

class DemoWeeklyReportController extends Controller
{
    private const TIMEZONE = 'Asia/Tokyo';

    public function __construct(private readonly GeminiWeeklyReportGenerator $generator) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'reports' => ['required', 'array', 'min:1', 'max:100'],
            'reports.*' => ['required', 'array:content,work_date,task_title'],
            'reports.*.content' => ['present', 'nullable', 'string', 'max:12000'],
            'reports.*.work_date' => ['required', 'date_format:Y-m-d'],
            'reports.*.task_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tasks' => ['present', 'array', 'max:100'],
            'tasks.*' => ['required', 'array:title,description,status,priority,due_date,created_at'],
            'tasks.*.title' => ['required', 'string', 'max:255'],
            'tasks.*.description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'tasks.*.status' => ['required', 'in:pending,in_progress,completed'],
            'tasks.*.priority' => ['required', 'in:low,medium,high'],
            'tasks.*.due_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'tasks.*.created_at' => ['required', 'date'],
        ]);

        $now = CarbonImmutable::now(self::TIMEZONE);
        $periodStart = $now->startOfWeek(Carbon::MONDAY);
        $periodEnd = $now->endOfWeek(Carbon::SUNDAY);
        $nextPeriodStart = $periodStart->addWeek();
        $startDate = $periodStart->toDateString();
        $endDate = $periodEnd->toDateString();

        $eligibleReports = collect($validated['reports'])
            ->filter(fn (array $report): bool => trim($report['content'] ?? '') !== ''
                && $report['work_date'] >= $startDate
                && $report['work_date'] <= $endDate)
            ->sortByDesc('work_date')
            ->values();

        if ($eligibleReports->isEmpty()) {
            return response()->json([
                'message' => '今週の作業報告がないため、週次レポートを生成できません。',
            ], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $workReportCount = $eligibleReports->count();
        $linkedReportCount = $eligibleReports->filter(fn (array $report): bool => isset($report['task_title'])
            && trim($report['task_title']) !== '')->count();
        $hasMoreReports = $workReportCount > GeminiWeeklyReportGenerator::MAX_REPORTS;
        $reports = $eligibleReports
            ->take(GeminiWeeklyReportGenerator::MAX_REPORTS)
            ->map(fn (array $report): array => [
                'work_date' => $report['work_date'],
                'task_title' => isset($report['task_title']) && trim($report['task_title']) !== ''
                    ? trim($report['task_title'])
                    : null,
                'content' => trim($report['content']),
            ])
            ->all();

        $periodStartUtc = $periodStart->utc();
        $nextPeriodStartUtc = $nextPeriodStart->utc();
        $currentTaskStatusCounts = array_fill_keys(['pending', 'in_progress', 'completed'], 0);
        $tasksCreatedCount = 0;
        $tasksDueThisWeekCount = 0;
        $tasks = [];

        foreach ($validated['tasks'] as $task) {
            $currentTaskStatusCounts[$task['status']]++;

            $createdAt = CarbonImmutable::parse($task['created_at'])->utc();
            if ($createdAt >= $periodStartUtc && $createdAt < $nextPeriodStartUtc) {
                $tasksCreatedCount++;
            }

            if (isset($task['due_date']) && $task['due_date'] !== null
                && $task['due_date'] >= $startDate && $task['due_date'] <= $endDate) {
                $tasksDueThisWeekCount++;
            }

            $tasks[] = [
                'title' => trim($task['title']),
                'description' => isset($task['description']) ? trim($task['description']) : null,
                'status' => $task['status'],
                'priority' => $task['priority'],
                'due_date' => $task['due_date'] ?? null,
            ];
        }

        $metrics = [
            'work_report_count' => $workReportCount,
            'linked_report_count' => $linkedReportCount,
            'tasks_created_count' => $tasksCreatedCount,
            'tasks_due_this_week_count' => $tasksDueThisWeekCount,
            'current_task_status_counts' => $currentTaskStatusCounts,
        ];

        try {
            $generatedReport = $this->generator->generate($reports, $metrics, $tasks);
        } catch (LengthException) {
            return response()->json([
                'message' => '週次レポートの入力文字数が上限を超えています。作業報告やタスクの内容を短くして再度お試しください。',
            ], JsonResponse::HTTP_REQUEST_ENTITY_TOO_LARGE);
        } catch (InvalidArgumentException) {
            return response()->json([
                'message' => '週次レポートを生成できませんでした。',
            ], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        } catch (UnexpectedValueException) {
            return response()->json([
                'message' => 'AIサービスから正しい形式の週次レポートを取得できませんでした。',
            ], JsonResponse::HTTP_BAD_GATEWAY);
        } catch (LogicException) {
            return response()->json([
                'message' => '週次レポート機能の設定が不足しています。管理者にお問い合わせください。',
            ], JsonResponse::HTTP_SERVICE_UNAVAILABLE);
        } catch (RuntimeException $exception) {
            $status = $exception->getCode() === 429 || $exception->getCode() >= 500
                ? JsonResponse::HTTP_SERVICE_UNAVAILABLE
                : JsonResponse::HTTP_BAD_GATEWAY;

            return response()->json([
                'message' => $status === JsonResponse::HTTP_SERVICE_UNAVAILABLE
                    ? 'AIサービスが一時的に利用できません。時間をおいて再度お試しください。'
                    : 'AIサービスとの通信に失敗しました。時間をおいて再度お試しください。',
            ], $status);
        }

        return response()->json([
            'data' => [
                'period' => [
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'timezone' => self::TIMEZONE,
                ],
                'metrics' => $metrics,
                'report_count_limited' => $hasMoreReports,
                ...$generatedReport,
            ],
        ]);
    }
}
