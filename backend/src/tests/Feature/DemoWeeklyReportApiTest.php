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

class DemoWeeklyReportApiTest extends TestCase
{
    use RefreshDatabase;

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
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_it_generates_a_non_persisted_report_from_the_browser_snapshot_and_calculates_metrics(): void
    {
        $this->fakeGeminiResponse();
        $payload = $this->validPayload();

        $this->postJson('/api/demo/weekly-reports/generate', $payload)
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
            ->assertJsonPath('data.metrics.tasks_created_count', 2)
            ->assertJsonPath('data.metrics.tasks_due_this_week_count', 2)
            ->assertJsonPath('data.metrics.current_task_status_counts.pending', 2)
            ->assertJsonPath('data.metrics.current_task_status_counts.in_progress', 1)
            ->assertJsonPath('data.metrics.current_task_status_counts.completed', 1)
            ->assertJsonPath('data.weekly_summary', '今週のデモ業務をまとめました。')
            ->assertJsonMissingPath('data.tasks_completed_this_week_count');

        Http::assertSent(fn (ClientRequest $request): bool => str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            'ブラウザ上で追加・編集した報告',
        ) && str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            'ブラウザ上で更新した商品検索タスク',
        ) && str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            '"tasks_created_count":2',
        ));

        $this->assertDatabaseCount('tasks', 0);
        $this->assertDatabaseCount('work_reports', 0);
        $this->assertDatabaseCount('report_ai_results', 0);
    }

    public function test_it_uses_tokyo_week_boundaries_for_reports_created_dates_and_due_dates(): void
    {
        $payload = $this->validPayload();
        $payload['reports'] = [
            ['content' => '月曜日開始', 'work_date' => '2026-12-14', 'task_title' => null],
            ['content' => '日曜日終了', 'work_date' => '2026-12-20', 'task_title' => null],
            ['content' => '開始前', 'work_date' => '2026-12-13', 'task_title' => null],
            ['content' => '翌週', 'work_date' => '2026-12-21', 'task_title' => null],
        ];
        $payload['tasks'] = [
            $this->task('境界内開始', 'completed', '2026-12-14', '2026-12-13T15:00:00Z'),
            $this->task('境界内終了', 'pending', '2026-12-20', '2026-12-20T14:59:59Z'),
            $this->task('開始前', 'in_progress', '2026-12-13', '2026-12-13T14:59:59Z'),
            $this->task('翌週', 'pending', '2026-12-21', '2026-12-20T15:00:00Z'),
        ];
        $this->fakeGeminiResponse();

        $this->postJson('/api/demo/weekly-reports/generate', $payload)
            ->assertOk()
            ->assertJsonPath('data.metrics.work_report_count', 2)
            ->assertJsonPath('data.metrics.tasks_created_count', 2)
            ->assertJsonPath('data.metrics.tasks_due_this_week_count', 2);

        Http::assertSent(fn (ClientRequest $request): bool => ! str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            '作業内容: 開始前',
        ) && ! str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            '作業内容: 翌週',
        ));
    }

    public function test_it_returns_422_when_there_are_no_analyzable_reports_this_week(): void
    {
        $payload = $this->validPayload();
        $payload['reports'] = [['content' => '先週の報告', 'work_date' => '2026-12-13', 'task_title' => null]];

        $this->postJson('/api/demo/weekly-reports/generate', $payload)
            ->assertUnprocessable()
            ->assertJsonPath('message', '今週の作業報告がないため、週次レポートを生成できません。');

        Http::assertNothingSent();
    }

    public function test_it_limits_generated_report_input_to_thirty_but_counts_all_weekly_reports(): void
    {
        $payload = $this->validPayload();
        $payload['reports'] = [];
        for ($index = 0; $index < 31; $index++) {
            $payload['reports'][] = [
                'content' => 'デモ報告 '.$index,
                'work_date' => '2026-12-16',
                'task_title' => $index % 2 === 0 ? '検索タスク' : null,
            ];
        }
        $this->fakeGeminiResponse();

        $this->postJson('/api/demo/weekly-reports/generate', $payload)
            ->assertOk()
            ->assertJsonPath('data.metrics.work_report_count', 31)
            ->assertJsonPath('data.metrics.linked_report_count', 16)
            ->assertJsonPath('data.report_count_limited', true);

        Http::assertSent(function (ClientRequest $request): bool {
            $prompt = (string) data_get($request->data(), 'contents.0.parts.0.text', '');

            return preg_match_all('/デモ報告 \d+/', $prompt) === 30;
        });
    }

    public function test_it_enforces_the_total_request_size_limit(): void
    {
        $response = $this->call('POST', '/api/demo/weekly-reports/generate', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'CONTENT_LENGTH' => '70000',
        ], json_encode($this->validPayload(), JSON_THROW_ON_ERROR));

        $response->assertStatus(413);
        Http::assertNothingSent();
    }

    public function test_it_rejects_prompts_over_sixteen_thousand_characters(): void
    {
        $payload = $this->validPayload();
        $payload['reports'] = [
            ['content' => str_repeat('a', 9000), 'work_date' => '2026-12-16', 'task_title' => null],
            ['content' => str_repeat('b', 9000), 'work_date' => '2026-12-15', 'task_title' => null],
        ];
        $payload['tasks'] = [];

        $this->postJson('/api/demo/weekly-reports/generate', $payload)
            ->assertStatus(413)
            ->assertJsonPath('message', '週次レポートの入力文字数が上限を超えています。作業報告やタスクの内容を短くして再度お試しください。');

        Http::assertNothingSent();
    }

    public function test_it_validates_dates_and_task_fields(): void
    {
        $payload = $this->validPayload();
        $payload['reports'][0]['work_date'] = '2026/12/16';
        $payload['tasks'][0]['status'] = 'unknown';
        $payload['tasks'][0]['due_date'] = 'not-a-date';

        $this->postJson('/api/demo/weekly-reports/generate', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reports.0.work_date', 'tasks.0.status', 'tasks.0.due_date']);
    }

    public function test_it_returns_a_safe_error_when_gemini_fails(): void
    {
        Http::fake(['gemini.test/*' => Http::response(['error' => ['message' => 'private upstream detail']], 429)]);

        $this->postJson('/api/demo/weekly-reports/generate', $this->validPayload())
            ->assertServiceUnavailable()
            ->assertJsonPath('message', 'AIサービスが一時的に利用できません。時間をおいて再度お試しください。')
            ->assertDontSee('private upstream detail');
    }

    public function test_it_returns_a_safe_error_when_gemini_connection_fails(): void
    {
        Http::fake(fn () => throw new ConnectionException('private upstream detail'));

        $this->postJson('/api/demo/weekly-reports/generate', $this->validPayload())
            ->assertStatus(502)
            ->assertJsonPath('message', 'AIサービスとの通信に失敗しました。時間をおいて再度お試しください。')
            ->assertDontSee('private upstream detail');
    }

    public function test_it_applies_the_server_side_rate_limit(): void
    {
        config(['services.demo_ai.per_ip_per_minute' => 3]);
        $this->fakeGeminiResponse();

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.70'])
                ->postJson('/api/demo/weekly-reports/generate', $this->validPayload())
                ->assertOk();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.70'])
            ->postJson('/api/demo/weekly-reports/generate', $this->validPayload())
            ->assertTooManyRequests();
    }

    public function test_existing_database_backed_weekly_report_endpoint_is_unchanged(): void
    {
        $user = User::factory()->create(['email' => 'test@example.com']);
        $task = Task::create([
            'user_id' => $user->id,
            'title' => '保存API用タスク',
            'status' => 'in_progress',
            'priority' => 'medium',
            'created_at' => '2026-12-16 03:00:00',
        ]);
        WorkReport::create([
            'user_id' => $user->id,
            'task_id' => $task->id,
            'content' => '保存済みAPI用の報告',
            'work_date' => '2026-12-16',
        ]);
        $this->fakeGeminiResponse();

        $this->postJson('/api/weekly-reports/generate')
            ->assertOk()
            ->assertJsonPath('data.metrics.work_report_count', 1)
            ->assertJsonPath('data.metrics.current_task_status_counts.in_progress', 1);
    }

    /** @return array{reports: list<array{content: string, work_date: string, task_title: ?string}>, tasks: list<array{title: string, description: ?string, status: string, priority: string, due_date: ?string, created_at: string}>} */
    private function validPayload(): array
    {
        return [
            'reports' => [
                ['content' => 'ブラウザ上で追加・編集した報告', 'work_date' => '2026-12-16', 'task_title' => 'ブラウザ上で更新した商品検索タスク'],
                ['content' => '関連タスクのない報告', 'work_date' => '2026-12-15', 'task_title' => null],
                ['content' => '先週の報告', 'work_date' => '2026-12-13', 'task_title' => null],
            ],
            'tasks' => [
                $this->task('ブラウザ上で更新した商品検索タスク', 'completed', '2026-12-14', '2026-12-14T01:00:00+09:00', '検索結果の表示を改善しました。'),
                $this->task('進行中のAPIタスク', 'in_progress', '2026-12-20', '2026-12-15T10:00:00Z'),
                $this->task('未着手タスクA', 'pending', null, '2026-12-13T14:59:00Z'),
                $this->task('未着手タスクB', 'pending', null, '2026-12-12T10:00:00Z'),
            ],
        ];
    }

    /** @return array{title: string, description: ?string, status: string, priority: string, due_date: ?string, created_at: string} */
    private function task(string $title, string $status, ?string $dueDate, string $createdAt, ?string $description = null): array
    {
        return [
            'title' => $title,
            'description' => $description,
            'status' => $status,
            'priority' => 'high',
            'due_date' => $dueDate,
            'created_at' => $createdAt,
        ];
    }

    private function fakeGeminiResponse(): void
    {
        Http::fake(['gemini.test/*' => Http::response([
            'candidates' => [[
                'content' => ['parts' => [[
                    'text' => json_encode([
                        'weekly_summary' => '今週のデモ業務をまとめました。',
                        'accomplishments' => ['検索機能の表示を改善しました。'],
                        'challenges' => ['レスポンス速度の確認が必要です。'],
                        'next_week_focus' => ['検索条件ごとの応答時間を測定します。'],
                    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ]]],
            ]],
        ])]);
    }
}
