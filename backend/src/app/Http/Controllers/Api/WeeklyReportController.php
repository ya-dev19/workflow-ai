<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\GeminiWeeklyReportGenerator;
use App\Services\TaskOwnerResolver;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use LengthException;
use LogicException;
use RuntimeException;
use UnexpectedValueException;

class WeeklyReportController extends Controller
{
    private const TIMEZONE = 'Asia/Tokyo';

    public function __construct(
        private readonly TaskOwnerResolver $ownerResolver,
        private readonly GeminiWeeklyReportGenerator $generator,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $owner = $this->ownerResolver->resolve($request);
        $now = CarbonImmutable::now(self::TIMEZONE);
        $periodStart = $now->startOfWeek(Carbon::MONDAY);
        $periodEnd = $now->endOfWeek(Carbon::SUNDAY);
        $nextPeriodStart = $periodStart->addWeek();

        $reportsQuery = $owner->workReports()
            ->whereDate('work_date', '>=', $periodStart->toDateString())
            ->whereDate('work_date', '<=', $periodEnd->toDateString());

        $workReportCount = (clone $reportsQuery)->count();
        if ($workReportCount === 0) {
            return response()->json([
                'message' => '今週の作業報告がないため、週次レポートを生成できません。',
            ], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $linkedReportCount = (clone $reportsQuery)->whereNotNull('task_id')->count();
        $hasMoreReports = $workReportCount > GeminiWeeklyReportGenerator::MAX_REPORTS;
        $reports = (clone $reportsQuery)
            ->with(['task' => fn ($query) => $query
                ->where('user_id', $owner->id)
                ->select(['id', 'title'])])
            ->select(['id', 'task_id', 'content', 'work_date'])
            ->orderByDesc('work_date')
            ->orderByDesc('id')
            ->limit(GeminiWeeklyReportGenerator::MAX_REPORTS)
            ->get();

        $periodStartUtc = $periodStart->utc();
        $nextPeriodStartUtc = $nextPeriodStart->utc();
        $tasks = $owner->tasks();
        $tasksCreatedCount = (clone $tasks)
            ->where('created_at', '>=', $periodStartUtc)
            ->where('created_at', '<', $nextPeriodStartUtc)
            ->count();
        $tasksDueThisWeekCount = (clone $tasks)
            ->whereDate('due_date', '>=', $periodStart->toDateString())
            ->whereDate('due_date', '<=', $periodEnd->toDateString())
            ->count();
        $currentTaskStatusCounts = array_fill_keys(['pending', 'in_progress', 'completed'], 0);
        foreach ((clone $tasks)->selectRaw('status, COUNT(*) as aggregate')->groupBy('status')->get() as $row) {
            if (array_key_exists($row->status, $currentTaskStatusCounts)) {
                $currentTaskStatusCounts[$row->status] = (int) $row->aggregate;
            }
        }

        $metrics = [
            'work_report_count' => $workReportCount,
            'linked_report_count' => $linkedReportCount,
            'tasks_created_count' => $tasksCreatedCount,
            'tasks_due_this_week_count' => $tasksDueThisWeekCount,
            'current_task_status_counts' => $currentTaskStatusCounts,
        ];
        $analysisInput = $reports->map(fn ($report): array => [
            'work_date' => $report->work_date->toDateString(),
            'task_title' => $report->task?->title,
            'content' => $report->content,
        ])->all();

        try {
            $generatedReport = $this->generator->generate($analysisInput, $metrics);
        } catch (LengthException) {
            return response()->json([
                'message' => '週次レポートの入力文字数が上限を超えています。今週の作業報告を短くして再度お試しください。',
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
                    'start_date' => $periodStart->toDateString(),
                    'end_date' => $periodEnd->toDateString(),
                    'timezone' => self::TIMEZONE,
                ],
                'metrics' => $metrics,
                'report_count_limited' => $hasMoreReports,
                ...$generatedReport,
            ],
        ]);
    }
}
