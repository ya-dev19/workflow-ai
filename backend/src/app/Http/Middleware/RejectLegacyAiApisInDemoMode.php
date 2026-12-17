<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RejectLegacyAiApisInDemoMode
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('app.demo_mode')) {
            return new JsonResponse([
                'message' => '公開デモでは一時データを使うデモ用AI APIをご利用ください。',
            ], JsonResponse::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
