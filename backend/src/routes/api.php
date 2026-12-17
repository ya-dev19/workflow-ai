<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Api\ReportAiAnalysisController;
use App\Http\Controllers\Api\DemoReportAiAnalysisController;
use App\Http\Controllers\Api\DemoWorkspaceController;
use App\Http\Controllers\Api\DemoWeeklyInsightsController;
use App\Http\Controllers\Api\DemoWeeklyReportController;
use App\Http\Controllers\Api\WeeklyInsightsController;
use App\Http\Controllers\Api\WeeklyReportController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\WorkReportController;
use App\Http\Middleware\RequireAuthenticationForProductionWrites;
use App\Http\Middleware\LimitDemoAnalysisRequestSize;
use App\Http\Middleware\LimitGeminiUsage;
use App\Http\Middleware\RejectLegacyAiApisInDemoMode;
use Illuminate\Support\Facades\Route;

// PHP の整数に変換できない長い ID はルート段階で拒否する。
Route::pattern('task', '[0-9]{1,18}');
Route::pattern('report', '[0-9]{1,18}');

Route::get('/dashboard', DashboardController::class);
Route::get('/demo/bootstrap', DemoWorkspaceController::class);
Route::post('/insights/weekly', [WeeklyInsightsController::class, 'store'])
    ->middleware([RejectLegacyAiApisInDemoMode::class, LimitGeminiUsage::class]);
Route::post('/weekly-reports/generate', [WeeklyReportController::class, 'store'])
    ->middleware([RejectLegacyAiApisInDemoMode::class, LimitGeminiUsage::class]);
Route::post('/demo/reports/analyze', [DemoReportAiAnalysisController::class, 'store'])
    ->middleware([LimitGeminiUsage::class, LimitDemoAnalysisRequestSize::class]);
Route::post('/demo/insights/weekly', [DemoWeeklyInsightsController::class, 'store'])
    ->middleware([LimitGeminiUsage::class, LimitDemoAnalysisRequestSize::class]);
Route::post('/demo/weekly-reports/generate', [DemoWeeklyReportController::class, 'store'])
    ->middleware([LimitGeminiUsage::class, LimitDemoAnalysisRequestSize::class]);

Route::get('/tasks', [TaskController::class, 'index']);
Route::get('/tasks/{task}', [TaskController::class, 'show']);
Route::middleware(RequireAuthenticationForProductionWrites::class)->group(function (): void {
    Route::post('/tasks', [TaskController::class, 'store']);
    Route::put('/tasks/{task}', [TaskController::class, 'update']);
    Route::patch('/tasks/{task}', [TaskController::class, 'update']);
    Route::patch('/tasks/{task}/status', [TaskController::class, 'updateStatus']);
    Route::delete('/tasks/{task}', [TaskController::class, 'destroy']);
});

Route::get('/reports', [WorkReportController::class, 'index']);
Route::get('/reports/{report}', [WorkReportController::class, 'show']);
Route::get('/reports/{report}/ai-results', [ReportAiAnalysisController::class, 'index']);
Route::middleware(RequireAuthenticationForProductionWrites::class)->group(function (): void {
    Route::post('/reports', [WorkReportController::class, 'store']);
    Route::put('/reports/{report}', [WorkReportController::class, 'update']);
    Route::patch('/reports/{report}', [WorkReportController::class, 'update']);
    Route::delete('/reports/{report}', [WorkReportController::class, 'destroy']);
    Route::post('/reports/{report}/analyze', [ReportAiAnalysisController::class, 'store'])
        ->middleware([RejectLegacyAiApisInDemoMode::class, LimitGeminiUsage::class]);
});
