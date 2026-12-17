<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DemoReportAiAnalysisApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.gemini.api_key' => 'mocked-for-http-test',
            'services.gemini.model' => 'test-model',
            'services.gemini.base_url' => 'https://gemini.test/v1beta',
        ]);
        Http::preventStrayRequests();
    }

    public function test_it_analyzes_transient_report_content_without_a_database_report(): void
    {
        $this->fakeGeminiResponse();

        $this->postJson('/api/demo/reports/analyze', [
            'content' => 'ブラウザ上だけで作業報告を作成しました。',
            'work_date' => '2026-12-17',
            'task_title' => 'デモタスク',
        ])->assertOk()
            ->assertJsonPath('data.summary', '報告内容を整理しました。')
            ->assertJsonPath('data.issues.0', '確認事項があります。')
            ->assertJsonPath('data.improvement_suggestions.0', '確認手順を記録します。');

        $this->assertDatabaseCount('work_reports', 0);
        $this->assertDatabaseCount('report_ai_results', 0);
    }

    public function test_it_rejects_empty_or_whitespace_report_content(): void
    {
        $this->postJson('/api/demo/reports/analyze', ['content' => ''])->assertUnprocessable();
        $this->postJson('/api/demo/reports/analyze', ['content' => " \n\t "])->assertUnprocessable();
    }

    public function test_it_rejects_report_content_over_the_character_limit(): void
    {
        $this->postJson('/api/demo/reports/analyze', ['content' => str_repeat('a', 12001)])
            ->assertUnprocessable();
    }

    public function test_it_rejects_requests_over_the_body_size_limit(): void
    {
        $this->call('POST', '/api/demo/reports/analyze', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'CONTENT_LENGTH' => '70000',
        ], json_encode(['content' => '短い報告'], JSON_THROW_ON_ERROR))
            ->assertStatus(413);
    }

    public function test_it_returns_a_safe_error_when_gemini_fails(): void
    {
        Http::fake(['gemini.test/*' => Http::response(['error' => ['message' => 'private details']], 429)]);

        $this->postJson('/api/demo/reports/analyze', ['content' => '分析対象の報告'])
            ->assertServiceUnavailable()
            ->assertJsonPath('message', 'AI分析サービスが一時的に利用できません。時間をおいて再度お試しください。')
            ->assertDontSee('private details');
    }

    public function test_it_returns_a_safe_error_when_gemini_returns_invalid_json(): void
    {
        Http::fake(['gemini.test/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => 'not-json']]]]],
        ])]);

        $this->postJson('/api/demo/reports/analyze', ['content' => '分析対象の報告'])
            ->assertStatus(502)
            ->assertJsonPath('message', 'AI分析サービスから正しい形式の応答を取得できませんでした。');

        $this->assertDatabaseCount('report_ai_results', 0);
    }

    public function test_it_applies_the_server_side_rate_limit(): void
    {
        config(['services.demo_ai.per_ip_per_minute' => 3]);
        $this->fakeGeminiResponse();

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.25'])
                ->postJson('/api/demo/reports/analyze', ['content' => '分析対象の報告'])
                ->assertOk();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.25'])
            ->postJson('/api/demo/reports/analyze', ['content' => '分析対象の報告'])
            ->assertTooManyRequests();

        $this->assertDatabaseCount('report_ai_results', 0);
    }

    public function test_legacy_database_analysis_endpoint_remains_available(): void
    {
        $user = User::factory()->create(['email' => 'test@example.com']);
        $report = WorkReport::create([
            'user_id' => $user->id,
            'content' => '既存APIで分析する保存済み報告',
            'work_date' => '2026-12-17',
        ]);
        $this->fakeGeminiResponse();

        $this->postJson("/api/reports/{$report->id}/analyze")
            ->assertCreated()
            ->assertJsonPath('data.work_report_id', $report->id);

        $this->assertDatabaseCount('report_ai_results', 1);
        $this->assertDatabaseHas('report_ai_results', ['work_report_id' => $report->id]);
    }

    private function fakeGeminiResponse(): void
    {
        Http::fake([
            'gemini.test/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'summary' => '報告内容を整理しました。',
                            'issues' => ['確認事項があります。'],
                            'improvement_suggestions' => ['確認手順を記録します。'],
                        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    ]]],
                ]],
            ]),
        ]);
    }
}
