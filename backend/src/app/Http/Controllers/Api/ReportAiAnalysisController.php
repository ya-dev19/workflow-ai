<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ReportAiResult;
use App\Models\WorkReport;
use App\Services\GeminiReportAnalyzer;
use App\Services\TaskOwnerResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use LengthException;
use LogicException;
use RuntimeException;
use UnexpectedValueException;

class ReportAiAnalysisController extends Controller
{
    public function __construct(
        private readonly TaskOwnerResolver $ownerResolver,
        private readonly GeminiReportAnalyzer $analyzer,
    ) {}

    public function store(Request $request, int $report): JsonResponse
    {
        $workReport = $this->ownedReport($request, $report);

        try {
            $analysis = $this->analyzer->analyze($workReport->content);
        } catch (InvalidArgumentException) {
            return response()->json([
                'message' => '作業報告に分析できる内容がありません。',
            ], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        } catch (UnexpectedValueException) {
            return response()->json([
                'message' => 'AI分析サービスから正しい形式の応答を取得できませんでした。',
            ], JsonResponse::HTTP_BAD_GATEWAY);
        } catch (LengthException) {
            return response()->json([
                'message' => '作業報告の入力文字数が上限を超えています。内容を短くして再度お試しください。',
            ], JsonResponse::HTTP_REQUEST_ENTITY_TOO_LARGE);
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

        $result = $workReport->aiResults()->create($analysis);

        return response()->json([
            'data' => $this->resultData($result),
        ], JsonResponse::HTTP_CREATED);
    }

    public function index(Request $request, int $report): JsonResponse
    {
        $workReport = $this->ownedReport($request, $report);

        $results = $workReport->aiResults()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => $results->map(fn (ReportAiResult $result): array => $this->resultData($result)),
        ]);
    }

    private function ownedReport(Request $request, int $report): WorkReport
    {
        return $this->ownerResolver->resolve($request)
            ->workReports()
            ->findOrFail($report);
    }

    /** @return array<string, int|string|array|null> */
    private function resultData(ReportAiResult $result): array
    {
        return [
            'id' => $result->id,
            'work_report_id' => $result->work_report_id,
            'summary' => $result->summary,
            'issues' => $result->issues,
            'improvement_suggestions' => $result->improvement_suggestions,
            'created_at' => $result->created_at?->toISOString(),
            'updated_at' => $result->updated_at?->toISOString(),
        ];
    }
}
