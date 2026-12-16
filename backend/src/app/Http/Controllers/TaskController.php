<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTaskRequest;
use App\Http\Requests\UpdateTaskRequest;
use App\Models\Task;
use App\Services\TaskOwnerResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class TaskController extends Controller
{
    public function __construct(private readonly TaskOwnerResolver $ownerResolver) {}

    public function index(Request $request): JsonResponse
    {
        $filters = Validator::make($request->query(), [
            'status' => ['sometimes', 'in:pending,in_progress,completed'],
            'priority' => ['sometimes', 'in:low,medium,high'],
            'due_date_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'due_date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:due_date_from'],
        ])->validate();

        $tasks = $this->ownerResolver->resolve($request)
            ->tasks()
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(isset($filters['priority']), fn ($query) => $query->where('priority', $filters['priority']))
            ->when(isset($filters['due_date_from']), fn ($query) => $query->whereDate('due_date', '>=', $filters['due_date_from']))
            ->when(isset($filters['due_date_to']), fn ($query) => $query->whereDate('due_date', '<=', $filters['due_date_to']))
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => $tasks->map(fn (Task $task): array => $this->taskData($task)),
        ]);
    }

    public function store(StoreTaskRequest $request): JsonResponse
    {
        $task = $this->ownerResolver->resolve($request)
            ->tasks()
            ->create($request->validated());

        return response()->json(['data' => $this->taskData($task)], JsonResponse::HTTP_CREATED);
    }

    public function show(Request $request, int $task): JsonResponse
    {
        return response()->json([
            'data' => $this->taskData($this->ownedTask($request, $task)),
        ]);
    }

    public function update(UpdateTaskRequest $request, int $task): JsonResponse
    {
        $ownedTask = $this->ownedTask($request, $task);
        $ownedTask->update($request->validated());

        return response()->json(['data' => $this->taskData($ownedTask->refresh())]);
    }

    public function updateStatus(Request $request, int $task): JsonResponse
    {
        $validated = Validator::make($request->all(), [
            'status' => ['required', 'in:pending,in_progress,completed'],
        ])->validate();

        $ownedTask = $this->ownedTask($request, $task);
        $ownedTask->update(['status' => $validated['status']]);

        return response()->json(['data' => $this->taskData($ownedTask->refresh())]);
    }

    public function destroy(Request $request, int $task): JsonResponse
    {
        $this->ownedTask($request, $task)->delete();

        return response()->json(null, JsonResponse::HTTP_NO_CONTENT);
    }

    private function ownedTask(Request $request, int $task): Task
    {
        return $this->ownerResolver->resolve($request)
            ->tasks()
            ->findOrFail($task);
    }

    /** @return array<string, int|string|null> */
    private function taskData(Task $task): array
    {
        return [
            'id' => $task->id,
            'user_id' => $task->user_id,
            'title' => $task->title,
            'description' => $task->description,
            'status' => $task->status,
            'priority' => $task->priority,
            'due_date' => $task->due_date?->toDateString(),
            'created_at' => $task->created_at?->toISOString(),
            'updated_at' => $task->updated_at?->toISOString(),
        ];
    }
}
