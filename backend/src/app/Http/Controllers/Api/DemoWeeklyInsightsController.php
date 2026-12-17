<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\GeminiWeeklyInsightsAnalyzer;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use LengthException;
use LogicException;
use RuntimeException;
use UnexpectedValueException;

class DemoWeeklyInsightsController extends Controller
{
    private const TIMEZONE = 'Asia/Tokyo';

    public function __construct(private readonly GeminiWeeklyInsightsAnalyzer $analyzer) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'reports' => ['required', 'array', 'min:1', 'max:100'],
            'reports.*' => ['required', 'array:content,work_date,task_title'],
            'reports.*.content' => ['present', 'nullable', 'string', 'max:12000'],
            'reports.*.work_date' => ['required', 'date_format:Y-m-d'],
            'reports.*.task_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tasks' => ['sometimes', 'array', 'max:100'],
            'tasks.*' => ['required', 'array:title,description,status,priority,due_date'],
            'tasks.*.title' => ['required', 'string', 'max:255'],
            'tasks.*.description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'tasks.*.status' => ['required', 'in:pending,in_progress,completed'],
            'tasks.*.priority' => ['required', 'in:low,medium,high'],
            'tasks.*.due_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        $today = CarbonImmutable::now(self::TIMEZONE);
        $periodStart = $today->startOfWeek(Carbon::MONDAY);
        $periodEnd = $today->endOfWeek(Carbon::SUNDAY);
        $startDate = $periodStart->toDateString();
        $endDate = $periodEnd->toDateString();

        $eligibleReports = collect($validated['reports'])
            ->filter(fn (array $report): bool => trim($report['content'] ?? '') !== ''
                && $report['work_date'] >= $startDate
                && $report['work_date'] <= $endDate)
            ->sortByDesc('work_date');

        if ($eligibleReports->isEmpty()) {
            return response()->json([
                'message' => '今週の作業報告がないため、AI分析を実行できません。',
            ], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $hasMoreReports = $eligibleReports->count() > GeminiWeeklyInsightsAnalyzer::MAX_REPORTS;
        $reports = $eligibleReports
            ->take(GeminiWeeklyInsightsAnalyzer::MAX_REPORTS)
            ->map(fn (array $report): array => [
                'work_date' => $report['work_date'],
                'task_title' => isset($report['task_title']) && trim($report['task_title']) !== ''
                    ? trim($report['task_title'])
                    : null,
                'content' => trim($report['content']),
            ])
            ->values();

        $tasks = collect($validated['tasks'] ?? [])->map(fn (array $task): array => [
            'title' => trim($task['title']),
            'description' => isset($task['description']) ? trim($task['description']) : null,
            'status' => $task['status'],
            'priority' => $task['priority'],
            'due_date' => $task['due_date'] ?? null,
        ])->all();

        try {
            $analysis = $this->analyzer->analyze($reports->all(), $tasks);
        } catch (LengthException) {
            return response()->json([
                'message' => '分析対象の報告とタスクが文字数の上限を超えています。内容を短くして再度お試しください。',
            ], JsonResponse::HTTP_REQUEST_ENTITY_TOO_LARGE);
        } catch (InvalidArgumentException) {
            return response()->json([
                'message' => '今週の作業報告を分析できませんでした。',
            ], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        } catch (UnexpectedValueException) {
            return response()->json([
                'message' => 'AI分析サービスから正しい形式の応答を取得できませんでした。',
            ], JsonResponse::HTTP_BAD_GATEWAY);
        } catch (LogicException) {
            return response()->json([
                'message' => 'AI分析機能の設定が不足しています。管理者にお問い合わせください。',
            ], JsonResponse::HTTP_SERVICE_UNAVAILABLE);
        } catch (RuntimeException $exception) {
            $status = $exception->getCode() === 429 || $exception->getCode() >= 500
                ? JsonResponse::HTTP_SERVICE_UNAVAILABLE
                : JsonResponse::HTTP_BAD_GATEWAY;

            return response()->json([
                'message' => $status === JsonResponse::HTTP_SERVICE_UNAVAILABLE
                    ? 'AI分析サービスが一時的に利用できません。時間をおいて再度お試しください。'
                    : 'AI分析サービスとの通信に失敗しました。時間をおいて再度お試しください。',
            ], $status);
        }

        return response()->json([
            'data' => [
                'period' => [
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'timezone' => self::TIMEZONE,
                ],
                'analyzed_report_count' => $reports->count(),
                'report_count_limited' => $hasMoreReports,
                ...$analysis,
            ],
        ]);
    }
}
