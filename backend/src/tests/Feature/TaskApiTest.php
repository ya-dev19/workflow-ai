<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskApiTest extends TestCase
{
    use RefreshDatabase;

    private User $developmentUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->developmentUser = User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);
    }

    public function test_it_lists_only_development_users_tasks_and_supports_filters(): void
    {
        $matchingTask = $this->createTask([
            'title' => '期限内の進行タスク',
            'status' => 'in_progress',
            'priority' => 'high',
            'due_date' => '2026-12-20',
        ]);
        $this->createTask(['title' => '別条件のタスク', 'status' => 'pending', 'priority' => 'low']);
        Task::create([
            'user_id' => User::factory()->create()->id,
            'title' => '他ユーザーのタスク',
            'status' => 'in_progress',
            'priority' => 'high',
        ]);

        $this->getJson('/api/tasks?status=in_progress&priority=high&due_date_from=2026-12-01&due_date_to=2026-12-31')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'user_id', 'title', 'description', 'status', 'priority', 'due_date']]])
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $matchingTask->id);

        $this->getJson('/api/tasks?due_date_to=2026-12-31')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $matchingTask->id);
    }

    public function test_it_creates_a_task_for_the_development_user_and_ignores_client_user_id(): void
    {
        $otherUser = User::factory()->create();

        $this->postJson('/api/tasks', [
            'user_id' => $otherUser->id,
            'title' => '新しいタスク',
            'description' => '作業内容',
            'status' => 'pending',
            'priority' => 'medium',
            'due_date' => '2026-12-31',
        ])->assertCreated()
            ->assertJsonPath('data.user_id', $this->developmentUser->id)
            ->assertJsonPath('data.title', '新しいタスク')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.priority', 'medium')
            ->assertJsonPath('data.due_date', '2026-12-31');

        $this->assertDatabaseHas('tasks', [
            'user_id' => $this->developmentUser->id,
            'title' => '新しいタスク',
        ]);
    }

    public function test_it_shows_a_task_owned_by_the_development_user(): void
    {
        $task = $this->createTask();

        $this->getJson("/api/tasks/{$task->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $task->id)
            ->assertJsonPath('data.title', $task->title);
    }

    public function test_it_updates_task_fields(): void
    {
        $task = $this->createTask();

        $this->putJson("/api/tasks/{$task->id}", [
            'title' => '更新後のタイトル',
            'description' => null,
            'priority' => 'high',
            'due_date' => '2027-01-15',
        ])->assertOk()
            ->assertJsonPath('data.title', '更新後のタイトル')
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.priority', 'high')
            ->assertJsonPath('data.due_date', '2027-01-15');
    }

    public function test_it_changes_task_status(): void
    {
        $task = $this->createTask();

        $this->patchJson("/api/tasks/{$task->id}/status", ['status' => 'completed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');
    }

    public function test_it_deletes_a_task(): void
    {
        $task = $this->createTask();

        $this->deleteJson("/api/tasks/{$task->id}")->assertNoContent();

        $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
    }

    public function test_it_rejects_invalid_task_input_and_filters(): void
    {
        $this->postJson('/api/tasks', [
            'title' => '',
            'status' => 'blocked',
            'priority' => 'urgent',
            'due_date' => 'not-a-date',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'status', 'priority', 'due_date']);

        $this->patchJson('/api/tasks/1/status', ['status' => 'blocked'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        $this->getJson('/api/tasks?status=unknown')->assertUnprocessable()->assertJsonValidationErrors(['status']);
    }

    public function test_it_hides_other_users_tasks_from_all_item_operations(): void
    {
        $task = Task::create([
            'user_id' => User::factory()->create()->id,
            'title' => '非公開タスク',
            'status' => 'pending',
            'priority' => 'medium',
        ]);

        $this->getJson('/api/tasks')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/tasks/{$task->id}")->assertNotFound();
        $this->putJson("/api/tasks/{$task->id}", ['title' => '書き換え'])->assertNotFound();
        $this->patchJson("/api/tasks/{$task->id}", ['status' => 'completed'])->assertNotFound();
        $this->patchJson("/api/tasks/{$task->id}/status", ['status' => 'completed'])->assertNotFound();
        $this->deleteJson("/api/tasks/{$task->id}")->assertNotFound();

        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'title' => '非公開タスク']);
    }

    public function test_it_returns_a_clear_error_when_the_development_user_is_missing(): void
    {
        $this->developmentUser->delete();

        $this->getJson('/api/tasks')
            ->assertStatus(503)
            ->assertJsonPath('message', '開発用ユーザーが見つかりません。データベースをSeederで初期化してください。');
    }

    /** @param array<string, mixed> $attributes */
    private function createTask(array $attributes = []): Task
    {
        return Task::create(array_merge([
            'user_id' => $this->developmentUser->id,
            'title' => 'テストタスク',
            'description' => 'タスクの説明',
            'status' => 'pending',
            'priority' => 'medium',
            'due_date' => null,
        ], $attributes));
    }
}
