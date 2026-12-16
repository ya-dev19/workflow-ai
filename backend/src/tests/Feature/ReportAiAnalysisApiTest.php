<?php

namespace Tests\Feature;

use App\Models\ReportAiResult;
use App\Models\User;
use App\Models\WorkReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ReportAiAnalysisApiTest extends TestCase
{
    use RefreshDatabase;

    private User $developmentUser;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.gemini.api_key' => 'mocked-for-http-test',
            'services.gemini.model' => 'test-model',
            'services.gemini.base_url' => 'https://gemini.test/v1beta',
        ]);
        Http::preventStrayRequests();

        $this->developmentUser = User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);
    }

    public function test_it_analyzes_a_report_and_saves_the_result(): void
    {
        $report = $this->createReport();
        $analysis = [
            'summary' => '見積書を作成して顧客へ送付しました。',
            'issues' => ['顧客からの回答待ちです。'],
            'improvement_suggestions' => ['回答予定日を記録しましょう。'],
        ];
        $this->fakeGeminiResponses($analysis);

        $response = $this->postJson("/api/reports/{$report->id}/analyze");

        $response->assertCreated()
            ->assertJsonStructure([
                'data' => ['id', 'work_report_id', 'summary', 'issues', 'improvement_suggestions', 'created_at', 'updated_at'],
            ])
            ->assertJsonPath('data.work_report_id', $report->id)
            ->assertJsonPath('data.summary', $analysis['summary'])
            ->assertJsonPath('data.issues.0', $analysis['issues'][0])
            ->assertJsonPath('data.improvement_suggestions.0', $analysis['improvement_suggestions'][0]);

        $this->assertDatabaseCount('report_ai_results', 1);
        $this->assertDatabaseHas('report_ai_results', [
            'work_report_id' => $report->id,
            'summary' => $analysis['summary'],
        ]);

        Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'POST'
            && str_contains($request->url(), '/models/test-model:generateContent')
            && str_contains((string) data_get($request->data(), 'contents.0.parts.0.text', ''), $report->content));
    }

    public function test_reanalysis_creates_a_new_result_without_overwriting_the_previous_one(): void
    {
        $report = $this->createReport();
        $this->fakeGeminiResponses(
            ['summary' => '1回目の要約', 'issues' => [], 'improvement_suggestions' => []],
            ['summary' => '2回目の要約', 'issues' => ['新しい問題'], 'improvement_suggestions' => ['新しい提案']],
        );

        $this->postJson("/api/reports/{$report->id}/analyze")->assertCreated();
        $this->postJson("/api/reports/{$report->id}/analyze")->assertCreated();

        $this->assertDatabaseCount('report_ai_results', 2);
        $this->assertDatabaseHas('report_ai_results', [
            'work_report_id' => $report->id,
            'summary' => '1回目の要約',
        ]);
        $this->assertDatabaseHas('report_ai_results', [
            'work_report_id' => $report->id,
            'summary' => '2回目の要約',
        ]);
    }

    public function test_it_returns_analysis_history_from_newest_to_oldest(): void
    {
        $report = $this->createReport();
        $older = $this->createResult($report, '古い要約');
        $older->forceFill(['created_at' => now()->subMinute()])->save();
        $newer = $this->createResult($report, '新しい要約');

        $this->getJson("/api/reports/{$report->id}/ai-results")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.0.summary', '新しい要約')
            ->assertJsonPath('data.1.id', $older->id)
            ->assertJsonPath('data.1.summary', '古い要約');
    }

    public function test_it_does_not_analyze_or_return_history_for_another_users_report(): void
    {
        $otherUser = User::factory()->create();
        $report = WorkReport::create([
            'user_id' => $otherUser->id,
            'content' => '別ユーザーの報告',
            'work_date' => '2026-12-16',
        ]);

        $this->postJson("/api/reports/{$report->id}/analyze")->assertNotFound();
        $this->getJson("/api/reports/{$report->id}/ai-results")->assertNotFound();

        $this->assertDatabaseCount('report_ai_results', 0);
        Http::assertNothingSent();
    }

    public function test_it_returns_a_safe_error_when_gemini_returns_invalid_json(): void
    {
        $report = $this->createReport();
        $this->fakeGeminiText('not valid JSON');

        $this->postJson("/api/reports/{$report->id}/analyze")
            ->assertStatus(502)
            ->assertJsonPath('message', 'AI分析サービスから正しい形式の応答を取得できませんでした。');

        $this->assertDatabaseCount('report_ai_results', 0);
    }

    public function test_it_returns_a_safe_error_when_gemini_returns_an_http_error(): void
    {
        $report = $this->createReport();
        Http::fake(['*' => Http::response(['error' => ['message' => 'sensitive upstream details']], 503)]);

        $this->postJson("/api/reports/{$report->id}/analyze")
            ->assertStatus(503)
            ->assertJsonPath('message', 'AI分析サービスが一時的に利用できません。時間をおいて再度お試しください。')
            ->assertJsonMissing(['message' => 'sensitive upstream details']);

        $this->assertDatabaseCount('report_ai_results', 0);
    }

    public function test_it_returns_a_safe_error_when_gemini_connection_fails(): void
    {
        $report = $this->createReport();
        Http::fake(fn () => throw new ConnectionException('simulated transport failure'));

        $this->postJson("/api/reports/{$report->id}/analyze")
            ->assertStatus(502)
            ->assertJsonPath('message', 'AI分析サービスとの通信に失敗しました。時間をおいて再度お試しください。');

        $this->assertDatabaseCount('report_ai_results', 0);
    }

    public function test_it_returns_the_resolver_error_when_the_development_user_is_missing(): void
    {
        $this->developmentUser->delete();

        $this->postJson('/api/reports/1/analyze')
            ->assertStatus(503)
            ->assertJsonPath('message', '開発用ユーザーが見つかりません。データベースをSeederで初期化してください。');

        $this->getJson('/api/reports/1/ai-results')
            ->assertStatus(503)
            ->assertJsonPath('message', '開発用ユーザーが見つかりません。データベースをSeederで初期化してください。');

        Http::assertNothingSent();
    }

    private function createReport(): WorkReport
    {
        return WorkReport::create([
            'user_id' => $this->developmentUser->id,
            'content' => '見積書を作成し、顧客に送付しました。回答を待っています。',
            'work_date' => '2026-12-16',
        ]);
    }

    private function createResult(WorkReport $report, string $summary): ReportAiResult
    {
        return $report->aiResults()->create([
            'summary' => $summary,
            'issues' => [],
            'improvement_suggestions' => [],
        ]);
    }

    /** @param array{summary: string, issues: list<string>, improvement_suggestions: list<string>} ...$analyses */
    private function fakeGeminiResponses(array ...$analyses): void
    {
        $sequence = Http::sequence();

        foreach ($analyses as $analysis) {
            $sequence->push($this->geminiResponse($analysis), 200);
        }

        Http::fake(['*' => $sequence]);
    }

    private function fakeGeminiText(string $text): void
    {
        Http::fake([
            '*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [['text' => $text]],
                    ],
                ]],
            ], 200),
        ]);
    }

    /** @param array{summary: string, issues: list<string>, improvement_suggestions: list<string>} $analysis
     *  @return array{candidates: array<int, array{content: array{parts: array<int, array{text: string}>}}>} }
     */
    private function geminiResponse(array $analysis): array
    {
        return [
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode($analysis, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    ]],
                ],
            ]],
        ];
    }
}
