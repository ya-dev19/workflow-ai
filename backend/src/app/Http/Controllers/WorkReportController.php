<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreWorkReportRequest;
use App\Http\Requests\UpdateWorkReportRequest;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkReport;
use App\Services\TaskOwnerResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class WorkReportController extends Controller
{
    public function __construct(private readonly TaskOwnerResolver $ownerResolver) {}

    public function index(Request $request): JsonResponse
    {
        $filters = Validator::make($request->query(), [
            'task_id' => ['sometimes', 'nullable', 'integer'],
            'work_date_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'work_date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:work_date_from'],
        ])->validate();

        $owner = $this->ownerResolver->resolve($request);
        $reports = $owner
            ->workReports()
            ->with(['task' => fn ($query) => $query->select('id', 'user_id', 'title')->where('user_id', $owner->id)])
            ->when(isset($filters['task_id']), fn ($query) => $query->where('task_id', $filters['task_id']))
            ->when(isset($filters['work_date_from']), fn ($query) => $query->whereDate('work_date', '>=', $filters['work_date_from']))
            ->when(isset($filters['work_date_to']), fn ($query) => $query->whereDate('work_date', '<=', $filters['work_date_to']))
            ->orderByDesc('work_date')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => $reports->map(fn (WorkReport $report): array => $this->reportData($report)),
        ]);
    }

    public function store(StoreWorkReportRequest $request): JsonResponse
    {
        $owner = $this->ownerResolver->resolve($request);
        $validated = $request->validated();
        $this->assertTaskBelongsToOwner($owner, $validated['task_id'] ?? null);

        $report = $this->loadOwnedTask($owner->workReports()->create($validated));

        return response()->json(['data' => $this->reportData($report)], JsonResponse::HTTP_CREATED);
    }

    public function show(Request $request, int $report): JsonResponse
    {
        return response()->json([
            'data' => $this->reportData($this->ownedReport($request, $report)),
        ]);
    }

    public function update(UpdateWorkReportRequest $request, int $report): JsonResponse
    {
        $owner = $this->ownerResolver->resolve($request);
        $ownedReport = $owner->workReports()->findOrFail($report);
        $validated = $request->validated();
        $this->assertTaskBelongsToOwner($owner, $validated['task_id'] ?? null);

        $ownedReport->update($validated);

        return response()->json([
            'data' => $this->reportData($this->loadOwnedTask($ownedReport->refresh())),
        ]);
    }

    public function destroy(Request $request, int $report): JsonResponse
    {
        $this->ownedReport($request, $report)->delete();

        return response()->json(null, JsonResponse::HTTP_NO_CONTENT);
    }

    private function ownedReport(Request $request, int $report): WorkReport
    {
        $report = $this->ownerResolver->resolve($request)
            ->workReports()
            ->findOrFail($report);

        return $this->loadOwnedTask($report);
    }

    private function loadOwnedTask(WorkReport $report): WorkReport
    {
        return $report->load(['task' => fn ($query) => $query
            ->select('id', 'user_id', 'title')->where('user_id', $report->user_id)]);
    }

    private function assertTaskBelongsToOwner(User $owner, ?int $taskId): void
    {
        if ($taskId !== null) {
            $owner->tasks()->findOrFail($taskId);
        }
    }

    /** @return array<string, int|string|null> */
    private function reportData(WorkReport $report): array
    {
        return [
            'id' => $report->id,
            'content' => $report->content,
            'work_date' => $report->work_date->toDateString(),
            'task_id' => $report->task?->id,
            'task_title' => $report->task?->title,
            'created_at' => $report->created_at?->toISOString(),
            'updated_at' => $report->updated_at?->toISOString(),
        ];
    }
}
