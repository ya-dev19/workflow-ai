<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use App\Exceptions\DemoAiDailyLimitExceeded;
use App\Exceptions\DemoAiUsageStoreUnavailable;
use Illuminate\Http\JsonResponse;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport([DemoAiDailyLimitExceeded::class]);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (DemoAiDailyLimitExceeded $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'message' => '本日のAI利用上限に達しました。明日以降に再度お試しください。',
            ], JsonResponse::HTTP_TOO_MANY_REQUESTS);
        });

        $exceptions->render(function (DemoAiUsageStoreUnavailable $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'message' => 'AI機能の利用状況を確認できないため、現在は利用できません。時間をおいて再度お試しください。',
            ], JsonResponse::HTTP_SERVICE_UNAVAILABLE);
        });
    })->create();
