<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Api\ReportAiAnalysisController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\WorkReportController;
use Illuminate\Support\Facades\Route;

Route::get('/dashboard', DashboardController::class);

Route::get('/tasks', [TaskController::class, 'index']);
Route::post('/tasks', [TaskController::class, 'store']);
Route::get('/tasks/{task}', [TaskController::class, 'show']);
Route::put('/tasks/{task}', [TaskController::class, 'update']);
Route::patch('/tasks/{task}', [TaskController::class, 'update']);
Route::patch('/tasks/{task}/status', [TaskController::class, 'updateStatus']);
Route::delete('/tasks/{task}', [TaskController::class, 'destroy']);

Route::get('/reports', [WorkReportController::class, 'index']);
Route::post('/reports', [WorkReportController::class, 'store']);
Route::get('/reports/{report}', [WorkReportController::class, 'show']);
Route::put('/reports/{report}', [WorkReportController::class, 'update']);
Route::patch('/reports/{report}', [WorkReportController::class, 'update']);
Route::delete('/reports/{report}', [WorkReportController::class, 'destroy']);
Route::post('/reports/{report}/analyze', [ReportAiAnalysisController::class, 'store']);
Route::get('/reports/{report}/ai-results', [ReportAiAnalysisController::class, 'index']);
