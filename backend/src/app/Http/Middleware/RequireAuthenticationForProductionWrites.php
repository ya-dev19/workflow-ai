<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireAuthenticationForProductionWrites
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('app.demo_mode')) {
            return new JsonResponse([
                'message' => '公開デモモードではデータの変更や保存はできません。',
            ], JsonResponse::HTTP_FORBIDDEN);
        }

        if (app()->environment('production') && $request->user() === null) {
            return new JsonResponse([
                'message' => '公開デモではデータの変更や保存を実行できません。',
            ], JsonResponse::HTTP_UNAUTHORIZED);
        }

        return $next($request);
    }
}
