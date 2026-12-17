<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkReport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class DemoAiUsageLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-17 12:00:00', 'Asia/Tokyo'));
        app()->instance('env', 'local');
        config([
            'app.demo_mode' => false,
            'services.demo_ai.per_ip_per_minute' => 10,
            'services.demo_ai.attempts_per_ip_per_minute' => 30,
            'services.demo_ai.daily_limit' => 100,
            'services.gemini.api_key' => 'mocked-for-http-test',
            'services.gemini.model' => 'test-model',
            'services.gemini.base_url' => 'https://gemini.test/v1beta',
            'cache.stores.database.connection' => null,
        ]);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_the_three_demo_routes_share_a_three_per_minute_ip_limit(): void
    {
        config(['services.demo_ai.per_ip_per_minute' => 3]);
        $this->fakeGeminiResponse();

        $this->analyzeDemoReport()->assertOk();
        $this->analyzeDemoInsights()->assertOk();
        $this->generateDemoWeeklyReport()->assertOk();
        $this->analyzeDemoReport()
            ->assertTooManyRequests()
            ->assertJsonPath('message', 'AI機能の利用上限に達しました。1分ほど待ってから再度お試しください。');

        Http::assertSentCount(3);
    }

    public function test_ten_successes_are_shared_across_routes_and_expire_after_sixty_seconds(): void
    {
        $this->fakeGeminiResponse();

        for ($i = 0; $i < 10; $i++) {
            match ($i % 3) {
                0 => $this->analyzeDemoReport()->assertOk(),
                1 => $this->analyzeDemoInsights()->assertOk(),
                2 => $this->generateDemoWeeklyReport()->assertOk(),
            };
        }

        $this->analyzeDemoReport()->assertTooManyRequests();
        Http::assertSentCount(10);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-17 12:01:01', 'Asia/Tokyo'));
        $this->generateDemoWeeklyReport()->assertOk();
        Http::assertSentCount(11);
    }

    public function test_failed_analyses_release_the_success_reservation(): void
    {
        config(['services.demo_ai.per_ip_per_minute' => 1]);
        $calls = 0;
        Http::fake(function () use (&$calls) {
            return match (++$calls) {
                1 => Http::response(['error' => 'private'], 503),
                2 => throw new ConnectionException('private'),
                3 => Http::response($this->geminiEnvelope(['summary' => 'invalid'])),
                default => Http::response($this->geminiEnvelope([
                    'summary' => '要約です。', 'issues' => [], 'improvement_suggestions' => [],
                ])),
            };
        });

        $this->postJson('/api/demo/reports/analyze', ['content' => ''])->assertUnprocessable();
        $this->analyzeDemoReport()->assertStatus(503);
        $this->analyzeDemoReport()->assertStatus(502);
        $this->analyzeDemoReport()->assertStatus(502);
        $this->analyzeDemoReport()->assertOk();
        $this->analyzeDemoReport()->assertTooManyRequests();
        $this->assertSame(4, $calls);
        Http::assertSentCount(3);
    }

    public function test_total_attempts_include_invalid_requests_and_are_limited_separately(): void
    {
        $this->fakeGeminiResponse();
        for ($i = 0; $i < 30; $i++) {
            $this->postJson('/api/demo/reports/analyze', ['content' => ''])->assertUnprocessable();
        }

        $this->analyzeDemoInsights()->assertTooManyRequests()
            ->assertJsonPath('message', 'AI機能の試行回数が上限に達しました。1分ほど待ってから再度お試しください。');
        Http::assertNothingSent();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-17 12:01:01', 'Asia/Tokyo'));
        $this->analyzeDemoReport()->assertOk();
        Http::assertSentCount(1);
    }

    public function test_attempt_limit_uses_the_last_sixty_seconds(): void
    {
        config(['services.demo_ai.attempts_per_ip_per_minute' => 2]);
        $this->fakeGeminiResponse();
        $this->postJson('/api/demo/reports/analyze', ['content' => ''])->assertUnprocessable();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-17 12:00:50', 'Asia/Tokyo'));
        $this->postJson('/api/demo/reports/analyze', ['content' => ''])->assertUnprocessable();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-17 12:01:01', 'Asia/Tokyo'));
        $this->postJson('/api/demo/reports/analyze', ['content' => ''])->assertUnprocessable();
        $this->analyzeDemoReport()->assertTooManyRequests();
        Http::assertNothingSent();
    }

    public function test_the_daily_limit_is_shared_by_every_demo_route_and_ip(): void
    {
        config([
            'services.demo_ai.per_ip_per_minute' => 10,
            'services.demo_ai.daily_limit' => 1,
        ]);
        $this->fakeGeminiResponse();

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.11'])
            ->analyzeDemoReport()
            ->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.12'])
            ->analyzeDemoInsights()
            ->assertTooManyRequests()
            ->assertJsonPath('message', '本日のAI利用上限に達しました。明日以降に再度お試しください。');
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.13'])
            ->generateDemoWeeklyReport()
            ->assertTooManyRequests();

        Http::assertSentCount(1);
    }

    public function test_the_daily_counter_resets_at_the_next_tokyo_date(): void
    {
        config([
            'services.demo_ai.per_ip_per_minute' => 10,
            'services.demo_ai.daily_limit' => 1,
        ]);
        $this->fakeGeminiResponse();

        $this->analyzeDemoReport()->assertOk();
        $this->analyzeDemoInsights()->assertTooManyRequests();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-18 00:00:01', 'Asia/Tokyo'));

        $this->generateDemoWeeklyReport()->assertOk();
        Http::assertSentCount(2);
    }

    public function test_the_ip_limit_resets_after_sixty_seconds(): void
    {
        config(['services.demo_ai.per_ip_per_minute' => 1]);
        $this->fakeGeminiResponse();

        $this->analyzeDemoReport()->assertOk();
        $this->analyzeDemoInsights()->assertTooManyRequests();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-17 12:01:01', 'Asia/Tokyo'));

        $this->analyzeDemoInsights()->assertOk();
        Http::assertSentCount(2);
    }

    public function test_invalid_input_does_not_consume_the_daily_gemini_quota(): void
    {
        config(['services.demo_ai.daily_limit' => 1]);
        $this->fakeGeminiResponse();

        $this->postJson('/api/demo/reports/analyze', ['content' => ''])->assertUnprocessable();
        $this->analyzeDemoInsights()->assertOk();
        $this->generateDemoWeeklyReport()->assertTooManyRequests();
        Http::assertSentCount(1);
    }

    public function test_parallel_daily_reservations_cannot_exceed_the_limit(): void
    {
        $this->assertParallelReservationsCannotExceedLimit('daily');
    }

    public function test_parallel_success_reservations_cannot_exceed_the_limit(): void
    {
        $this->assertParallelReservationsCannotExceedLimit('success');
    }

    private function assertParallelReservationsCannotExceedLimit(string $mode): void
    {
        $database = tempnam(sys_get_temp_dir(), 'gemini-quota-');
        $this->assertNotFalse($database);
        $gate = $database.'.start';
        $processes = [];

        try {
            // 業務DBとは独立した一時SQLiteで、複数プロセスの競合を確認する。
            $connection = new \PDO('sqlite:'.$database);
            $connection->exec('CREATE TABLE cache (key TEXT PRIMARY KEY, value TEXT NOT NULL, expiration INTEGER NOT NULL)');
            $connection = null;

            for ($i = 0; $i < 12; $i++) {
                $process = new Process([PHP_BINARY, base_path('tests/Fixtures/reserve-gemini-quota.php'), $database, $gate, $mode]);
                $process->setTimeout(20);
                $process->start();
                $processes[] = $process;
            }
            touch($gate);

            $results = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
                $results[] = trim($process->getOutput());
            }

            $this->assertEmpty(array_diff($results, ['allowed', 'limited', 'unavailable']));
            $this->assertGreaterThanOrEqual(1, count(array_filter($results, fn ($result) => $result === 'allowed')));
            $this->assertLessThanOrEqual(3, count(array_filter($results, fn ($result) => $result === 'allowed')));

            // 競合後の残り枠も順に確保し、上限到達後に拒否されることを確認する。
            for ($i = 0; $i < 4; $i++) {
                $process = new Process([PHP_BINARY, base_path('tests/Fixtures/reserve-gemini-quota.php'), $database, $gate, $mode]);
                $process->mustRun();
                $results[] = trim($process->getOutput());
            }
            $this->assertSame(3, count(array_filter($results, fn ($result) => $result === 'allowed')));
            $this->assertContains('limited', $results);
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
            if (is_file($gate)) {
                unlink($gate);
            }
            if (is_file($database)) {
                unlink($database);
            }
        }
    }

    public function test_an_unavailable_database_cache_rejects_the_request(): void
    {
        config(['cache.stores.database.connection' => 'missing_demo_ai_connection']);
        $this->fakeGeminiResponse();

        $this->analyzeDemoReport()
            ->assertServiceUnavailable()
            ->assertJsonPath('message', 'AI機能の利用状況を確認できないため、現在は利用できません。時間をおいて再度お試しください。');

        Http::assertNothingSent();
    }

    public function test_the_body_size_limit_runs_before_an_ai_quota_is_reserved(): void
    {
        $this->fakeGeminiResponse();
        $body = json_encode(['content' => str_repeat('a', 70000)], JSON_THROW_ON_ERROR);
        $response = $this->call('POST', '/api/demo/reports/analyze', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'CONTENT_LENGTH' => (string) strlen($body),
        ], $body);

        $response->assertStatus(413);
        $this->assertSame(0, Cache::store('database')->get(
            'demo-ai:daily:'.CarbonImmutable::now('Asia/Tokyo')->toDateString(),
            0,
        ));
        Http::assertNothingSent();
    }

    public function test_normal_mode_keeps_the_legacy_analysis_api_and_limits_it_too(): void
    {
        config(['services.demo_ai.per_ip_per_minute' => 3]);
        $owner = User::factory()->create(['email' => 'test@example.com']);
        $report = WorkReport::create([
            'user_id' => $owner->id,
            'content' => '通常モードの保存済み作業報告です。',
            'work_date' => '2026-12-17',
        ]);
        $this->fakeGeminiResponse();

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->postJson("/api/reports/{$report->id}/analyze")->assertCreated();
        }

        $this->postJson("/api/reports/{$report->id}/analyze")->assertTooManyRequests();

        $this->assertDatabaseCount('report_ai_results', 3);
        Http::assertSentCount(3);
    }

    public function test_demo_mode_continues_to_reject_the_legacy_gemini_routes(): void
    {
        config(['app.demo_mode' => true]);

        $this->postJson('/api/insights/weekly')->assertForbidden();
        $this->postJson('/api/weekly-reports/generate')->assertForbidden();
        $this->postJson('/api/reports/999/analyze')->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_generator_requests_include_output_token_and_schema_limits(): void
    {
        $this->fakeGeminiResponse();

        $this->analyzeDemoReport()->assertOk();
        $this->analyzeDemoInsights()->assertOk();
        $this->generateDemoWeeklyReport()->assertOk();

        $requests = Http::recorded()->map(fn ($pair) => $pair[0])->values();
        $this->assertSame([1024, 2048, 1536], $requests->map(
            fn ($request) => data_get($request->data(), 'generationConfig.maxOutputTokens'),
        )->all());
        $this->assertSame(5, data_get($requests[0]->data(), 'generationConfig.responseSchema.properties.issues.maxItems'));
        $this->assertSame(400, data_get($requests[0]->data(), 'generationConfig.responseSchema.properties.issues.items.maxLength'));
        $this->assertSame(5, data_get($requests[1]->data(), 'generationConfig.responseSchema.properties.improvement_priorities.maxItems'));
        $this->assertSame(5, data_get($requests[2]->data(), 'generationConfig.responseSchema.properties.accomplishments.maxItems'));
    }

    public function test_each_demo_analyzer_rejects_responses_over_its_array_limit(): void
    {
        Http::fakeSequence('gemini.test/*')
            ->push($this->geminiEnvelope([
                'summary' => '要約です。',
                'issues' => array_fill(0, 6, '問題'),
                'improvement_suggestions' => [],
            ]))
            ->push($this->geminiEnvelope([
                'weekly_summary' => '要約です。',
                'problem_trends' => array_fill(0, 6, '傾向'),
                'recurring_issues' => [],
                'bottlenecks' => [],
                'improvement_priorities' => [],
                'overall_suggestions' => [],
            ]))
            ->push($this->geminiEnvelope([
                'weekly_summary' => '要約です。',
                'accomplishments' => array_fill(0, 6, '実績'),
                'challenges' => [],
                'next_week_focus' => [],
            ]));

        $this->analyzeDemoReport()->assertStatus(502);
        $this->analyzeDemoInsights()->assertStatus(502);
        $this->generateDemoWeeklyReport()->assertStatus(502);
        Http::assertSentCount(3);
    }

    public function test_analyzer_rejects_a_string_that_exceeds_its_output_limit(): void
    {
        Http::fake(['gemini.test/*' => Http::response($this->geminiEnvelope([
            'summary' => str_repeat('あ', 1001),
            'issues' => [],
            'improvement_suggestions' => [],
        ]))]);

        $this->analyzeDemoReport()->assertStatus(502);
        Http::assertSentCount(1);
    }

    public function test_forwarded_for_header_does_not_change_the_ip_limit_without_a_trusted_proxy(): void
    {
        config(['services.demo_ai.per_ip_per_minute' => 1]);
        $this->fakeGeminiResponse();

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.20'])
            ->analyzeDemoReport()
            ->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.20'])
            ->postJson('/api/demo/insights/weekly', [
                'reports' => [[
                    'content' => '今週の作業報告です。',
                    'work_date' => CarbonImmutable::now('Asia/Tokyo')->toDateString(),
                ]],
            ], ['X-Forwarded-For' => '198.51.100.55'])
            ->assertTooManyRequests();

        Http::assertSentCount(1);
    }

    private function analyzeDemoReport()
    {
        return $this->postJson('/api/demo/reports/analyze', ['content' => 'デモの作業報告です。']);
    }

    private function analyzeDemoInsights()
    {
        return $this->postJson('/api/demo/insights/weekly', [
            'reports' => [[
                'content' => '今週の作業報告です。',
                'work_date' => CarbonImmutable::now('Asia/Tokyo')->toDateString(),
            ]],
        ]);
    }

    private function generateDemoWeeklyReport()
    {
        return $this->postJson('/api/demo/weekly-reports/generate', [
            'reports' => [[
                'content' => '今週の作業報告です。',
                'work_date' => CarbonImmutable::now('Asia/Tokyo')->toDateString(),
            ]],
            'tasks' => [],
        ]);
    }

    /** @param array<string, mixed> $result
     *  @return array{candidates: list<array{content: array{parts: list<array{text: string}>}}>}
     */
    private function geminiEnvelope(array $result): array
    {
        return [
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    ]],
                ],
            ]],
        ];
    }

    private function fakeGeminiResponse(): void
    {
        Http::fake(['gemini.test/*' => Http::response($this->geminiEnvelope([
            'summary' => '作業報告を確認しました。',
            'issues' => [],
            'improvement_suggestions' => [],
            'weekly_summary' => '今週の内容をまとめました。',
            'problem_trends' => [],
            'recurring_issues' => [],
            'bottlenecks' => [],
            'improvement_priorities' => [],
            'overall_suggestions' => [],
            'accomplishments' => [],
            'challenges' => [],
            'next_week_focus' => [],
        ]))]);
    }
}
