<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\GeminiWeeklyInsightsAnalyzer;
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

class WeeklyInsightsController extends Controller
{
    private const TIMEZONE = 'Asia/Tokyo';

    public function __construct(
        private readonly TaskOwnerResolver $ownerResolver,
        private readonly GeminiWeeklyInsightsAnalyzer $analyzer,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $owner = $this->ownerResolver->resolve($request);
        $today = CarbonImmutable::now(self::TIMEZONE);
        $periodStart = $today->startOfWeek(Carbon::MONDAY);
        $periodEnd = $today->endOfWeek(Carbon::SUNDAY);

        $reports = $owner->workReports()
            ->whereDate('work_date', '>=', $periodStart->toDateString())
            ->whereDate('work_date', '<=', $periodEnd->toDateString())
            ->with('task:id,title')
            ->select(['id', 'task_id', 'content', 'work_date'])
            ->orderByDesc('work_date')
            ->orderByDesc('id')
            ->limit(GeminiWeeklyInsightsAnalyzer::MAX_REPORTS + 1)
            ->get();

        if ($reports->isEmpty()) {
            return response()->json([
                'message' => '今週の作業報告がないため、AI分析を実行できません。',
            ], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $hasMoreReports = $reports->count() > GeminiWeeklyInsightsAnalyzer::MAX_REPORTS;
        $reports = $reports->take(GeminiWeeklyInsightsAnalyzer::MAX_REPORTS);
        $analysisInput = $reports->map(fn ($report): array => [
            'work_date' => $report->work_date->toDateString(),
            'task_title' => $report->task?->title,
            'content' => $report->content,
        ])->all();

        try {
            $analysis = $this->analyzer->analyze($analysisInput);
        } catch (LengthException) {
            return response()->json([
                'message' => '分析対象の報告が上限を超えています。今週の報告内容を短くして再度お試しください。',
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
                    'start_date' => $periodStart->toDateString(),
                    'end_date' => $periodEnd->toDateString(),
                    'timezone' => self::TIMEZONE,
                ],
                'analyzed_report_count' => $reports->count(),
                'report_count_limited' => $hasMoreReports,
                ...$analysis,
            ],
        ]);
    }
}
