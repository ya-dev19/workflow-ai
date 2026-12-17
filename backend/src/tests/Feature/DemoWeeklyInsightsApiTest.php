<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DemoWeeklyInsightsApiTest extends TestCase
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

    public function test_it_analyzes_browser_snapshot_data_without_database_records(): void
    {
        $this->fakeGeminiResponse();

        $this->postJson('/api/demo/insights/weekly', $this->validPayload())
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'period' => ['start_date', 'end_date', 'timezone'],
                    'analyzed_report_count',
                    'report_count_limited',
                    'weekly_summary',
                    'problem_trends',
                    'recurring_issues',
                    'bottlenecks',
                    'improvement_priorities' => [['priority', 'title', 'reason', 'suggestion']],
                    'overall_suggestions',
                ],
            ])
            ->assertJsonPath('data.period.start_date', '2026-12-14')
            ->assertJsonPath('data.period.end_date', '2026-12-20')
            ->assertJsonPath('data.period.timezone', 'Asia/Tokyo')
            ->assertJsonPath('data.analyzed_report_count', 1)
            ->assertJsonPath('data.weekly_summary', '今週の業務を分析しました。');

        Http::assertSent(fn (ClientRequest $request): bool => str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            'デモ中に編集した検索遅延の報告',
        ) && str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            'ブラウザ上で変更した検索API改善',
        ) && str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            '優先度: high',
        ));

        $this->assertDatabaseCount('tasks', 0);
        $this->assertDatabaseCount('work_reports', 0);
        $this->assertDatabaseCount('report_ai_results', 0);
    }

    public function test_it_filters_reports_to_the_tokyo_monday_through_sunday_period(): void
    {
        $payload = $this->validPayload();
        $payload['reports'][] = [
            'content' => '先週の報告は分析対象外',
            'work_date' => '2026-12-13',
            'task_title' => null,
        ];
        $payload['reports'][] = [
            'content' => '来週の報告は分析対象外',
            'work_date' => '2026-12-21',
            'task_title' => null,
        ];
        $this->fakeGeminiResponse();

        $this->postJson('/api/demo/insights/weekly', $payload)
            ->assertOk()
            ->assertJsonPath('data.analyzed_report_count', 1);

        Http::assertSent(fn (ClientRequest $request): bool => ! str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            '先週の報告は分析対象外',
        ) && ! str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            '来週の報告は分析対象外',
        ));
    }

    public function test_it_returns_a_validation_error_when_there_are_no_analyzable_reports(): void
    {
        $payload = $this->validPayload();
        $payload['reports'] = [[
            'content' => " \n ",
            'work_date' => '2026-12-16',
            'task_title' => null,
        ]];

        $this->postJson('/api/demo/insights/weekly', $payload)
            ->assertUnprocessable()
            ->assertJsonPath('message', '今週の作業報告がないため、AI分析を実行できません。');

        Http::assertNothingSent();
    }

    public function test_it_limits_analysis_to_the_latest_thirty_reports(): void
    {
        $payload = $this->validPayload();
        $payload['reports'] = [];
        for ($index = 0; $index < 31; $index++) {
            $payload['reports'][] = [
                'content' => '週次報告 '.$index,
                'work_date' => '2026-12-'.sprintf('%02d', 14 + ($index % 7)),
                'task_title' => null,
            ];
        }
        $this->fakeGeminiResponse();

        $this->postJson('/api/demo/insights/weekly', $payload)
            ->assertOk()
            ->assertJsonPath('data.analyzed_report_count', 30)
            ->assertJsonPath('data.report_count_limited', true);

        Http::assertSent(function (ClientRequest $request): bool {
            $prompt = (string) data_get($request->data(), 'contents.0.parts.0.text', '');

            return preg_match_all('/週次報告 \d+/', $prompt) === 30;
        });
    }

    public function test_it_enforces_the_total_request_size_limit(): void
    {
        $body = json_encode($this->validPayload(), JSON_THROW_ON_ERROR);
        $response = $this->call('POST', '/api/demo/insights/weekly', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'CONTENT_LENGTH' => '70000',
        ], $body);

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

        $this->postJson('/api/demo/insights/weekly', $payload)
            ->assertStatus(413)
            ->assertJsonPath('message', '分析対象の報告とタスクが文字数の上限を超えています。内容を短くして再度お試しください。');

        Http::assertNothingSent();
    }

    public function test_it_validates_report_dates_and_task_fields(): void
    {
        $payload = $this->validPayload();
        $payload['reports'][0]['work_date'] = '2026/12/16';
        $payload['tasks'][0]['status'] = 'unknown';

        $this->postJson('/api/demo/insights/weekly', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reports.0.work_date', 'tasks.0.status']);
    }

    public function test_it_returns_safe_errors_for_gemini_failures(): void
    {
        Http::fake(['gemini.test/*' => Http::response(['error' => ['message' => 'private upstream detail']], 429)]);

        $this->postJson('/api/demo/insights/weekly', $this->validPayload())
            ->assertServiceUnavailable()
            ->assertJsonPath('message', 'AI分析サービスが一時的に利用できません。時間をおいて再度お試しください。')
            ->assertDontSee('private upstream detail');
    }

    public function test_it_returns_a_safe_error_when_gemini_connection_fails(): void
    {
        Http::fake(fn () => throw new ConnectionException('private upstream detail'));

        $this->postJson('/api/demo/insights/weekly', $this->validPayload())
            ->assertStatus(502)
            ->assertJsonPath('message', 'AI分析サービスとの通信に失敗しました。時間をおいて再度お試しください。')
            ->assertDontSee('private upstream detail');
    }

    public function test_it_applies_the_server_side_rate_limit(): void
    {
        config(['services.demo_ai.per_ip_per_minute' => 3]);
        $this->fakeGeminiResponse();

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.42'])
                ->postJson('/api/demo/insights/weekly', $this->validPayload())
                ->assertOk();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.42'])
            ->postJson('/api/demo/insights/weekly', $this->validPayload())
            ->assertTooManyRequests();
    }

    public function test_existing_database_backed_weekly_insights_route_is_unchanged(): void
    {
        User::factory()->create(['email' => 'test@example.com']);
        $this->assertDatabaseCount('work_reports', 0);
        $this->postJson('/api/insights/weekly')
            ->assertUnprocessable()
            ->assertJsonPath('message', '今週の作業報告がないため、AI分析を実行できません。');
        Http::assertNothingSent();
    }

    /** @return array{reports: list<array{content: string, work_date: string, task_title: ?string}>, tasks: list<array{title: string, description: ?string, status: string, priority: string, due_date: ?string}>} */
    private function validPayload(): array
    {
        return [
            'reports' => [[
                'content' => 'デモ中に編集した検索遅延の報告',
                'work_date' => '2026-12-16',
                'task_title' => '商品検索APIの改善',
            ]],
            'tasks' => [[
                'title' => 'ブラウザ上で変更した検索API改善',
                'description' => '検索結果の取得処理を確認する',
                'status' => 'in_progress',
                'priority' => 'high',
                'due_date' => '2026-12-18',
            ]],
        ];
    }

    private function fakeGeminiResponse(): void
    {
        Http::fake(['gemini.test/*' => Http::response([
            'candidates' => [[
                'content' => ['parts' => [[
                    'text' => json_encode([
                        'weekly_summary' => '今週の業務を分析しました。',
                        'problem_trends' => ['検索応答に時間がかかる傾向があります。'],
                        'recurring_issues' => [],
                        'bottlenecks' => [],
                        'improvement_priorities' => [[
                            'priority' => 'high',
                            'title' => '検索処理の改善',
                            'reason' => '報告で遅延が確認されています。',
                            'suggestion' => '検索条件とクエリを見直します。',
                        ]],
                        'overall_suggestions' => ['検索時間を継続して計測します。'],
                    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ]]],
            ]],
        ])]);
    }
}
