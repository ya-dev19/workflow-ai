<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LimitDemoAnalysisRequestSize
{
    private const MAX_BYTES = 65536;

    public function handle(Request $request, Closure $next): Response
    {
        $contentLength = (int) $request->server('CONTENT_LENGTH', 0);

        if ($contentLength > self::MAX_BYTES || strlen($request->getContent()) > self::MAX_BYTES) {
            return new JsonResponse([
                'message' => '送信データが大きすぎます。作業報告を短くして再度お試しください。',
            ], JsonResponse::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }

        return $next($request);
    }
}
