<?php

namespace App\Http\Middleware;

use App\Services\GeminiIpQuota;
use App\Services\GeminiUsageCachePruner;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class LimitGeminiUsage
{
    public function handle(Request $request, Closure $next): Response
    {
        $perIpLimit = config('services.demo_ai.per_ip_per_minute');
        $attemptLimit = config('services.demo_ai.attempts_per_ip_per_minute');

        if (! is_int($perIpLimit) || $perIpLimit < 1 || ! is_int($attemptLimit) || $attemptLimit < 1) {
            return $this->unavailableResponse();
        }

        try {
            app(GeminiUsageCachePruner::class)->maybePrune();
            $ipHash = hash('sha256', (string) ($request->ip() ?? 'unknown'));
            // 入力エラーを含む直近60秒間の試行を共有する。
            $quota = app(GeminiIpQuota::class);
            $allowed = $quota->recordAttempt($ipHash, $attemptLimit);
            if (! $allowed) {
                return new JsonResponse([
                    'message' => 'AI機能の試行回数が上限に達しました。1分ほど待ってから再度お試しください。',
                ], JsonResponse::HTTP_TOO_MANY_REQUESTS);
            }

            $token = $quota->reserve($ipHash, $perIpLimit);
        } catch (Throwable) {
            return $this->unavailableResponse();
        }

        if ($token === null) {
            return new JsonResponse([
                'message' => 'AI機能の利用上限に達しました。1分ほど待ってから再度お試しください。',
            ], JsonResponse::HTTP_TOO_MANY_REQUESTS);
        }

        $request->attributes->set('gemini_quota_reserved', true);
        $request->attributes->set('gemini_response_validated', false);

        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            try {
                $quota->finish($ipHash, $token, (bool) $request->attributes->get('gemini_response_validated'));
            } catch (Throwable) {
                return $this->unavailableResponse();
            }

            throw $exception;
        }

        try {
            $quota->finish($ipHash, $token, (bool) $request->attributes->get('gemini_response_validated'));
        } catch (Throwable) {
            return $this->unavailableResponse();
        }

        return $response;
    }

    private function unavailableResponse(): JsonResponse
    {
        return new JsonResponse([
            'message' => 'AI機能の利用状況を確認できないため、現在は利用できません。時間をおいて再度お試しください。',
        ], JsonResponse::HTTP_SERVICE_UNAVAILABLE);
    }
}
