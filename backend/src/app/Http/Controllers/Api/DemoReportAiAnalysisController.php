<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\GeminiReportAnalyzer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use LengthException;
use LogicException;
use RuntimeException;
use UnexpectedValueException;

class DemoReportAiAnalysisController extends Controller
{
    public function __construct(private readonly GeminiReportAnalyzer $analyzer) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'content' => ['required', 'string', 'max:12000'],
            'work_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'task_title' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $content = trim($validated['content']);
        if ($content === '') {
            return response()->json([
                'message' => '作業報告の本文を入力してください。',
            ], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $analysisContent = implode("\n", array_filter([
            isset($validated['work_date']) ? '作業日: '.$validated['work_date'] : null,
            isset($validated['task_title']) ? '関連タスク: '.$validated['task_title'] : null,
            "作業内容:\n{$content}",
        ], fn (?string $value): bool => $value !== null));

        try {
            $analysis = $this->analyzer->analyze($analysisContent);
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

        return response()->json(['data' => $analysis]);
    }
}
