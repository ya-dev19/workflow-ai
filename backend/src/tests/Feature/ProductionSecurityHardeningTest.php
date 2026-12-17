<?php

namespace Tests\Feature;

use App\Exceptions\DemoAiDailyLimitExceeded;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkReport;
use App\Services\GeminiUsageCachePruner;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class ProductionSecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_inconsistent_task_ownership_is_hidden_on_every_report_read(): void
    {
        $owner = User::factory()->create(['email' => 'test@example.com']);
        $other = User::factory()->create();
        $task = Task::create(['user_id' => $owner->id, 'title' => '自分のタスク', 'status' => 'pending', 'priority' => 'low']);
        $foreign = Task::create(['user_id' => $other->id, 'title' => '非公開タスク', 'status' => 'pending', 'priority' => 'low']);
        $valid = WorkReport::create(['user_id' => $owner->id, 'task_id' => $task->id, 'content' => '正常', 'work_date' => '2026-12-17']);
        $invalid = WorkReport::create(['user_id' => $owner->id, 'task_id' => $foreign->id, 'content' => '不整合', 'work_date' => '2026-12-17']);

        $this->getJson('/api/reports')->assertOk()->assertDontSee('非公開タスク')
            ->assertJsonFragment(['id' => $invalid->id, 'task_id' => null, 'task_title' => null])
            ->assertJsonFragment(['id' => $valid->id, 'task_id' => $task->id, 'task_title' => '自分のタスク']);
        $this->getJson("/api/reports/{$invalid->id}")->assertOk()
            ->assertJsonPath('data.task_id', null)->assertJsonPath('data.task_title', null);
        $this->getJson('/api/dashboard')->assertOk()->assertDontSee('非公開タスク')
            ->assertJsonFragment(['task_title' => null])
            ->assertJsonFragment(['task_title' => '自分のタスク']);
    }

    public function test_non_numeric_ids_are_not_found(): void
    {
        foreach (['/api/tasks/no-id', '/api/reports/no-id', '/api/reports/no-id/ai-results'] as $path) {
            $this->getJson($path)->assertNotFound();
        }
        $this->patchJson('/api/tasks/no-id/status')->assertNotFound();
        $this->postJson('/api/reports/no-id/analyze')->assertNotFound();
        $this->getJson('/api/tasks/999999999999999999999999')->assertNotFound();
        $this->getJson('/api/reports/999999999999999999999999')->assertNotFound();
    }

    public function test_pruning_is_bounded_and_preserves_live_and_unrelated_cache(): void
    {
        $prefix = Cache::store('database')->getStore()->getPrefix();
        $expired = now()->timestamp - 120;
        $rows = [];
        for ($i = 0; $i < 70; $i++) {
            $rows[] = ['key' => $prefix.'demo-ai:attempt:'.hash('sha256', (string) $i), 'value' => serialize([]), 'expiration' => $expired];
        }
        $live = $prefix.'demo-ai:success:'.str_repeat('a', 64);
        $other = $prefix.'other:cache';
        $similar = $prefix.'demo-ai:attempt:unrelated';
        foreach ([$live => now()->timestamp + 300, $other => $expired, $similar => $expired] as $key => $expiration) {
            $rows[] = ['key' => $key, 'value' => serialize([]), 'expiration' => $expiration];
        }
        DB::table('cache')->insert($rows);

        $pruner = app(GeminiUsageCachePruner::class);
        $this->assertSame(50, $pruner->prune());
        $this->assertSame(20, $pruner->prune());
        $this->assertSame(0, $pruner->prune());
        foreach ([$live, $other, $similar] as $key) {
            $this->assertDatabaseHas('cache', ['key' => $key]);
        }
    }

    public function test_expected_daily_limit_is_not_reported_but_unexpected_errors_are(): void
    {
        $handler = app(ExceptionHandler::class);
        $this->assertFalse($handler->shouldReport(new DemoAiDailyLimitExceeded()));
        $this->assertTrue($handler->shouldReport(new RuntimeException()));
    }
}
