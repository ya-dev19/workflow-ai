<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\User;
use App\Models\WorkReport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WeeklyReportApiTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-16 12:00:00', 'Asia/Tokyo'));
        config([
            'app.timezone' => 'UTC',
            'services.gemini.api_key' => 'mocked-for-http-test',
            'services.gemini.model' => 'test-model',
            'services.gemini.base_url' => 'https://gemini.test/v1beta',
        ]);
        Http::preventStrayRequests();

        $this->owner = User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_it_generates_a_weekly_report_with_server_calculated_metrics(): void
    {
        $task = $this->createTask([
            'title' => '商品一覧の検索改善',
            'status' => 'in_progress',
            'due_date' => '2026-12-18',
            'created_at' => '2026-12-15 01:00:00',
        ]);
        $this->createReport('検索処理を見直して表示速度を改善しました。', '2026-12-16', $task->id);
        $this->createReport('商品データの確認を行いました。', '2026-12-15');
        $this->createTask([
            'title' => '完了タスク',
            'status' => 'completed',
            'due_date' => '2026-12-20',
            'created_at' => '2026-12-13 00:00:00',
        ]);
        $this->createTask([
            'title' => '未着手タスク',
            'status' => 'pending',
            'due_date' => '2026-12-21',
            'created_at' => '2026-12-13 00:00:00',
        ]);
        $this->fakeGeminiResponse($this->validReport());

        $this->postJson('/api/weekly-reports/generate', ['user_id' => 999, 'report_id' => 999])
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'period' => ['start_date', 'end_date', 'timezone'],
                    'metrics' => [
                        'work_report_count',
                        'linked_report_count',
                        'tasks_created_count',
                        'tasks_due_this_week_count',
                        'current_task_status_counts' => ['pending', 'in_progress', 'completed'],
                    ],
                    'report_count_limited',
                    'weekly_summary',
                    'accomplishments',
                    'challenges',
                    'next_week_focus',
                ],
            ])
            ->assertJsonPath('data.period.start_date', '2026-12-14')
            ->assertJsonPath('data.period.end_date', '2026-12-20')
            ->assertJsonPath('data.period.timezone', 'Asia/Tokyo')
            ->assertJsonPath('data.metrics.work_report_count', 2)
            ->assertJsonPath('data.metrics.linked_report_count', 1)
            ->assertJsonPath('data.metrics.tasks_created_count', 1)
            ->assertJsonPath('data.metrics.tasks_due_this_week_count', 2)
            ->assertJsonPath('data.metrics.current_task_status_counts.pending', 1)
            ->assertJsonPath('data.metrics.current_task_status_counts.in_progress', 1)
            ->assertJsonPath('data.metrics.current_task_status_counts.completed', 1)
            ->assertJsonPath('data.report_count_limited', false)
            ->assertJsonPath('data.weekly_summary', '今週は商品検索の改善を進めました。');

        Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'POST'
            && str_contains($request->url(), '/models/test-model:generateContent')
            && str_contains((string) data_get($request->data(), 'contents.0.parts.0.text', ''), 'Laravel集計値:')
            && str_contains((string) data_get($request->data(), 'contents.0.parts.0.text', ''), '検索処理を見直して表示速度を改善しました。'));
        $this->assertDatabaseCount('report_ai_results', 0);
    }

    public function test_it_uses_the_monday_to_sunday_period_in_tokyo_and_counts_task_creation_in_tokyo_time(): void
    {
        $this->createReport('月曜日を含む', '2026-12-14');
        $this->createReport('日曜日を含む', '2026-12-20');
        $this->createReport('前週の日曜日を除外', '2026-12-13');
        $this->createReport('翌週の月曜日を除外', '2026-12-21');
        $this->createTask([
            'title' => 'Tokyo週開始ちょうど',
            'status' => 'pending',
            'created_at' => '2026-12-13 15:00:00',
        ]);
        $this->createTask([
            'title' => 'Tokyo週開始直前',
            'status' => 'pending',
            'created_at' => '2026-12-13 14:59:59',
        ]);
        $this->fakeGeminiResponse($this->validReport());

        $this->postJson('/api/weekly-reports/generate')
            ->assertOk()
            ->assertJsonPath('data.period.start_date', '2026-12-14')
            ->assertJsonPath('data.period.end_date', '2026-12-20')
            ->assertJsonPath('data.metrics.work_report_count', 2)
            ->assertJsonPath('data.metrics.tasks_created_count', 1);

        Http::assertSent(fn (ClientRequest $request): bool => str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            '月曜日を含む',
        ) && str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            '日曜日を含む',
        ) && ! str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            '前週の日曜日を除外',
        ) && ! str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            '翌週の月曜日を除外',
        ));
    }

    public function test_it_excludes_another_users_reports_and_tasks(): void
    {
        $this->createReport('自分の報告', '2026-12-16');
        $otherUser = User::factory()->create();
        Task::create([
            'user_id' => $otherUser->id,
            'title' => '他人のタスク',
            'status' => 'completed',
            'priority' => 'high',
            'due_date' => '2026-12-16',
        ]);
        WorkReport::create([
            'user_id' => $otherUser->id,
            'content' => '他人の機密報告',
            'work_date' => '2026-12-16',
        ]);
        $this->fakeGeminiResponse($this->validReport());

        $this->postJson('/api/weekly-reports/generate')
            ->assertOk()
            ->assertJsonPath('data.metrics.work_report_count', 1)
            ->assertJsonPath('data.metrics.tasks_due_this_week_count', 0)
            ->assertJsonPath('data.metrics.current_task_status_counts.completed', 0);

        Http::assertSent(fn (ClientRequest $request): bool => str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            '自分の報告',
        ) && ! str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            '他人の機密報告',
        ) && ! str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            '他人のタスク',
        ));
    }

    public function test_it_returns_422_when_there_are_no_reports_this_week(): void
    {
        $this->createReport('先週の報告', '2026-12-13');

        $this->postJson('/api/weekly-reports/generate')
            ->assertStatus(422)
            ->assertJsonPath('message', '今週の作業報告がないため、週次レポートを生成できません。');

        Http::assertNothingSent();
    }

    public function test_it_maps_gemini_http_errors_to_a_safe_service_unavailable_response(): void
    {
        $this->createReport('HTTPエラー確認用報告', '2026-12-16');
        Http::fake(['*' => Http::response(['error' => ['message' => 'private upstream detail']], 429)]);

        $this->postJson('/api/weekly-reports/generate')
            ->assertStatus(503)
            ->assertJsonPath('message', 'AIサービスが一時的に利用できません。時間をおいて再度お試しください。')
            ->assertJsonMissing(['message' => 'private upstream detail']);
    }

    public function test_it_maps_gemini_connection_failures_to_a_safe_bad_gateway_response(): void
    {
        $this->createReport('通信失敗確認用報告', '2026-12-16');
        Http::fake(fn () => throw new ConnectionException('private connection detail'));

        $this->postJson('/api/weekly-reports/generate')
            ->assertStatus(502)
            ->assertJsonPath('message', 'AIサービスとの通信に失敗しました。時間をおいて再度お試しください。')
            ->assertJsonMissing(['message' => 'private connection detail']);
    }

    public function test_it_maps_invalid_gemini_json_to_a_safe_bad_gateway_response(): void
    {
        $this->createReport('不正JSON確認用報告', '2026-12-16');
        Http::fake(['*' => Http::response([
            'candidates' => [[
                'content' => ['parts' => [['text' => '{broken json']]],
            ]],
        ], 200)]);

        $this->postJson('/api/weekly-reports/generate')
            ->assertStatus(502)
            ->assertJsonPath('message', 'AIサービスから正しい形式の週次レポートを取得できませんでした。');
    }

    public function test_it_limits_gemini_input_to_thirty_reports_and_reports_the_limit(): void
    {
        for ($number = 1; $number <= 31; $number++) {
            $this->createReport(sprintf('週報内容[%02d]', $number), '2026-12-16');
        }
        $this->fakeGeminiResponse($this->validReport());

        $this->postJson('/api/weekly-reports/generate')
            ->assertOk()
            ->assertJsonPath('data.metrics.work_report_count', 31)
            ->assertJsonPath('data.report_count_limited', true);

        Http::assertSent(fn (ClientRequest $request): bool => str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            '週報内容[31]',
        ) && ! str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            '週報内容[01]',
        ));
    }

    public function test_it_rejects_prompts_over_sixteen_thousand_characters_without_calling_gemini(): void
    {
        $this->createReport(str_repeat('あ', 16000), '2026-12-16');

        $this->postJson('/api/weekly-reports/generate')
            ->assertStatus(413)
            ->assertJsonPath('message', '週次レポートの入力文字数が上限を超えています。今週の作業報告を短くして再度お試しください。');

        Http::assertNothingSent();
    }

    public function test_it_returns_503_when_gemini_configuration_is_missing(): void
    {
        $this->createReport('設定不足確認用報告', '2026-12-16');
        config(['services.gemini.api_key' => '']);

        $this->postJson('/api/weekly-reports/generate')
            ->assertStatus(503)
            ->assertJsonPath('message', '週次レポート機能の設定が不足しています。管理者にお問い合わせください。');

        Http::assertNothingSent();
    }

    /** @param array<string, mixed> $attributes */
    private function createTask(array $attributes): Task
    {
        $createdAt = $attributes['created_at'] ?? null;
        unset($attributes['created_at']);

        $task = Task::create(array_merge([
            'user_id' => $this->owner->id,
            'title' => 'テストタスク',
            'status' => 'pending',
            'priority' => 'medium',
            'due_date' => null,
        ], $attributes));

        if (is_string($createdAt)) {
            $task->timestamps = false;
            $task->created_at = $createdAt;
            $task->save();
        }

        return $task;
    }

    private function createReport(string $content, string $workDate, ?int $taskId = null): WorkReport
    {
        return WorkReport::create([
            'user_id' => $this->owner->id,
            'task_id' => $taskId,
            'content' => $content,
            'work_date' => $workDate,
        ]);
    }

    /** @param array<string, mixed> $report */
    private function fakeGeminiResponse(array $report): void
    {
        Http::fake(['*' => Http::response([
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode($report, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    ]],
                ],
            ]],
        ], 200)]);
    }

    /** @return array{weekly_summary: string, accomplishments: list<string>, challenges: list<string>, next_week_focus: list<string>} */
    private function validReport(): array
    {
        return [
            'weekly_summary' => '今週は商品検索の改善を進めました。',
            'accomplishments' => ['検索処理を見直しました。'],
            'challenges' => [],
            'next_week_focus' => ['改善後の表示速度を確認します。'],
        ];
    }
}
