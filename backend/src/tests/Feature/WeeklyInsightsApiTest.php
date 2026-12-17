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

class WeeklyInsightsApiTest extends TestCase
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

    public function test_it_analyzes_this_weeks_reports_and_returns_unsaved_insights(): void
    {
        $task = Task::create([
            'user_id' => $this->owner->id,
            'title' => '商品一覧の検索改善',
            'status' => 'in_progress',
            'priority' => 'high',
        ]);
        $this->createReport('商品一覧の検索が遅く、取得処理を改善しました。', '2026-12-16', $task->id);
        $this->createReport('検索結果を確認し、読み込み時間を再計測しました。', '2026-12-15');
        $this->fakeGeminiResponse($this->validAnalysis());

        $this->postJson('/api/insights/weekly', ['user_id' => 999, 'report_ids' => [999]])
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
            ->assertJsonPath('data.analyzed_report_count', 2)
            ->assertJsonPath('data.report_count_limited', false)
            ->assertJsonPath('data.weekly_summary', '今週は検索処理の改善に取り組みました。')
            ->assertJsonPath('data.improvement_priorities.0.priority', 'high');

        Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'POST'
            && str_contains($request->url(), '/models/test-model:generateContent')
            && str_contains((string) data_get($request->data(), 'contents.0.parts.0.text', ''), '商品一覧の検索改善')
            && str_contains((string) data_get($request->data(), 'contents.0.parts.0.text', ''), '2026-12-15'));

        $this->assertDatabaseCount('report_ai_results', 0);
    }

    public function test_it_includes_only_reports_from_monday_through_sunday_in_tokyo_time(): void
    {
        $this->createReport('週の開始日に含める', '2026-12-14');
        $this->createReport('週の終了日に含める', '2026-12-20');
        $this->createReport('週の開始前なので除外', '2026-12-13');
        $this->createReport('次週なので除外', '2026-12-21');
        $this->fakeGeminiResponse($this->validAnalysis());

        $this->postJson('/api/insights/weekly')
            ->assertOk()
            ->assertJsonPath('data.analyzed_report_count', 2);

        Http::assertSent(fn (ClientRequest $request): bool => str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            '週の開始日に含める',
        ) && str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            '週の終了日に含める',
        ) && ! str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            '週の開始前なので除外',
        ) && ! str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            '次週なので除外',
        ));
    }

    public function test_it_never_includes_another_users_reports(): void
    {
        $this->createReport('対象ユーザーの報告', '2026-12-16');
        $otherUser = User::factory()->create();
        WorkReport::create([
            'user_id' => $otherUser->id,
            'content' => '他ユーザーだけの機密報告',
            'work_date' => '2026-12-16',
        ]);
        $this->fakeGeminiResponse($this->validAnalysis());

        $this->postJson('/api/insights/weekly')
            ->assertOk()
            ->assertJsonPath('data.analyzed_report_count', 1);

        Http::assertSent(fn (ClientRequest $request): bool => str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            '対象ユーザーの報告',
        ) && ! str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            '他ユーザーだけの機密報告',
        ));
    }

    public function test_it_returns_a_clear_error_when_no_reports_exist_this_week(): void
    {
        $this->createReport('先週の報告', '2026-12-13');

        $this->postJson('/api/insights/weekly')
            ->assertStatus(422)
            ->assertJsonPath('message', '今週の作業報告がないため、AI分析を実行できません。');

        Http::assertNothingSent();
        $this->assertDatabaseCount('report_ai_results', 0);
    }

    public function test_it_returns_a_safe_error_when_gemini_connection_fails(): void
    {
        $this->createReport('通信失敗を確認する報告', '2026-12-16');
        Http::fake(fn () => throw new ConnectionException('private upstream detail'));

        $this->postJson('/api/insights/weekly')
            ->assertStatus(502)
            ->assertJsonPath('message', 'AI分析サービスとの通信に失敗しました。時間をおいて再度お試しください。')
            ->assertJsonMissing(['message' => 'private upstream detail']);

        $this->assertDatabaseCount('report_ai_results', 0);
    }

    public function test_it_returns_a_safe_error_when_gemini_returns_invalid_json(): void
    {
        $this->createReport('不正な応答を確認する報告', '2026-12-16');
        Http::fake(['*' => Http::response([
            'candidates' => [[
                'content' => ['parts' => [['text' => '{broken json']]],
            ]],
        ], 200)]);

        $this->postJson('/api/insights/weekly')
            ->assertStatus(502)
            ->assertJsonPath('message', 'AI分析サービスから正しい形式の応答を取得できませんでした。');

        $this->assertDatabaseCount('report_ai_results', 0);
    }

    public function test_it_limits_analysis_to_the_latest_thirty_reports(): void
    {
        for ($number = 1; $number <= 31; $number++) {
            $this->createReport(sprintf('内容番号[%02d]', $number), '2026-12-16');
        }
        $this->fakeGeminiResponse($this->validAnalysis());

        $this->postJson('/api/insights/weekly')
            ->assertOk()
            ->assertJsonPath('data.analyzed_report_count', 30)
            ->assertJsonPath('data.report_count_limited', true);

        Http::assertSent(fn (ClientRequest $request): bool => str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            '内容番号[31]',
        ) && ! str_contains(
            (string) data_get($request->data(), 'contents.0.parts.0.text', ''),
            '内容番号[01]',
        ));

        $this->assertDatabaseCount('report_ai_results', 0);
    }

    public function test_it_rejects_prompts_that_exceed_the_character_limit_without_calling_gemini(): void
    {
        $this->createReport(str_repeat('あ', 17000), '2026-12-16');

        $this->postJson('/api/insights/weekly')
            ->assertStatus(413)
            ->assertJsonPath('message', '分析対象の報告が上限を超えています。今週の報告内容を短くして再度お試しください。');

        Http::assertNothingSent();
        $this->assertDatabaseCount('report_ai_results', 0);
    }

    public function test_it_maps_gemini_rate_limits_to_service_unavailable(): void
    {
        $this->createReport('レート制限を確認する報告', '2026-12-16');
        Http::fake(['*' => Http::response(['error' => ['message' => 'private rate limit detail']], 429)]);

        $this->postJson('/api/insights/weekly')
            ->assertStatus(503)
            ->assertJsonPath('message', 'AI分析サービスが一時的に利用できません。時間をおいて再度お試しください。')
            ->assertJsonMissing(['message' => 'private rate limit detail']);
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

    /** @param array<string, mixed> $analysis */
    private function fakeGeminiResponse(array $analysis): void
    {
        Http::fake(['*' => Http::response([
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode($analysis, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    ]],
                ],
            ]],
        ], 200)]);
    }

    /** @return array<string, mixed> */
    private function validAnalysis(): array
    {
        return [
            'weekly_summary' => '今週は検索処理の改善に取り組みました。',
            'problem_trends' => ['検索結果の表示に時間がかかる報告がありました。'],
            'recurring_issues' => [],
            'bottlenecks' => [],
            'improvement_priorities' => [[
                'priority' => 'high',
                'title' => '検索結果の表示速度',
                'reason' => '複数の報告で遅さが言及されています。',
                'suggestion' => '検索条件に応じたデータ取得を計測し、改善箇所を絞りましょう。',
            ]],
            'overall_suggestions' => ['改善前後の検索時間を継続して記録しましょう。'],
        ];
    }
}
