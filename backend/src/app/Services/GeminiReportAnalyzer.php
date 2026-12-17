<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LengthException;
use LogicException;
use RuntimeException;
use UnexpectedValueException;

class GeminiReportAnalyzer
{
    public const MAX_PROMPT_CHARACTERS = 13000;

    private const MAX_RESPONSE_CHARACTERS = 6000;

    private const MAX_LIST_ITEMS = 5;

    /**
     * Analyze a work report and return its summary, issues, and improvement suggestions.
     *
     * @return array{summary: string, issues: list<string>, improvement_suggestions: list<string>}
     * @throws InvalidArgumentException When the report body is empty.
     * @throws LogicException When Gemini configuration is incomplete.
     * @throws RuntimeException When the Gemini API request fails. The exception code is
     *                          1 for connection failures or the HTTP status for API errors.
     * @throws UnexpectedValueException When Gemini returns invalid JSON or an invalid result shape.
     */
    public function analyze(string $reportContent): array
    {
        if (trim($reportContent) === '') {
            throw new InvalidArgumentException('作業報告の本文を指定してください。');
        }

        $apiKey = config('services.gemini.api_key');
        $model = config('services.gemini.model');
        $baseUrl = config('services.gemini.base_url');

        if (! is_string($apiKey) || trim($apiKey) === ''
            || ! is_string($model) || trim($model) === ''
            || ! is_string($baseUrl) || trim($baseUrl) === '') {
            throw new LogicException('Gemini APIの設定が不足しています。');
        }

        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'summary' => ['type' => 'STRING', 'maxLength' => 1000],
                'issues' => [
                    'type' => 'ARRAY',
                    'maxItems' => self::MAX_LIST_ITEMS,
                    'items' => ['type' => 'STRING', 'maxLength' => 400],
                ],
                'improvement_suggestions' => [
                    'type' => 'ARRAY',
                    'maxItems' => self::MAX_LIST_ITEMS,
                    'items' => ['type' => 'STRING', 'maxLength' => 400],
                ],
            ],
            'required' => ['summary', 'issues', 'improvement_suggestions'],
        ];

        $prompt = <<<'PROMPT'
あなたは小規模事業者の業務改善を支援するアシスタントです。以下の作業報告を読み、日本語で分析してください。

- summary: 作業内容を簡潔にまとめた文字列
- issues: 報告から読み取れる問題点の配列。問題が見当たらない場合は空配列
- improvement_suggestions: 実行可能な改善提案の配列。提案がない場合は空配列
- summaryは1000文字以内、issuesとimprovement_suggestionsはそれぞれ最大5件、各項目は400文字以内にしてください。

報告に書かれていない事実は推測せず、指定されたJSON形式で結果だけを返してください。

作業報告:
PROMPT;

        $fullPrompt = $prompt."\n\n".$reportContent;
        if (Str::length($fullPrompt) > self::MAX_PROMPT_CHARACTERS) {
            throw new LengthException('作業報告が入力文字数の上限を超えています。');
        }

        $url = rtrim($baseUrl, '/').'/models/'.rawurlencode($model).':generateContent';

        // 入力と設定の検証後、外部通信の直前に共有利用枠を確保する。
        app(GeminiDailyUsageCounter::class)->reserve();

        try {
            $response = Http::acceptJson()
                ->withHeaders(['x-goog-api-key' => $apiKey])
                ->connectTimeout(10)
                ->timeout(30)
                ->post($url, [
                    'contents' => [[
                        'parts' => [[
                            'text' => $fullPrompt,
                        ]],
                    ]],
                    'generationConfig' => [
                        'maxOutputTokens' => 1024,
                        'responseMimeType' => 'application/json',
                        'responseSchema' => $schema,
                    ],
                ]);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            throw new RuntimeException('Gemini APIへの接続に失敗しました。', 1);
        }

        if (! $response->successful()) {
            throw new RuntimeException(
                'Gemini APIがHTTPエラーを返しました。',
                $response->status(),
            );
        }

        $responseBody = $response->json();
        if (! is_array($responseBody)) {
            throw new UnexpectedValueException('Gemini APIが不正なJSONを返しました。');
        }

        $parts = data_get($responseBody, 'candidates.0.content.parts');

        if (! is_array($parts)) {
            throw new UnexpectedValueException('Gemini APIの応答に分析結果がありません。');
        }

        $textParts = [];
        foreach ($parts as $part) {
            if (is_array($part) && isset($part['text']) && is_string($part['text'])) {
                $textParts[] = $part['text'];
            }
        }

        $json = trim(implode('', $textParts));
        if ($json === '') {
            throw new UnexpectedValueException('Gemini APIの応答に分析結果がありません。');
        }
        if (Str::length($json) > self::MAX_RESPONSE_CHARACTERS) {
            throw new UnexpectedValueException('Gemini APIの応答サイズが上限を超えています。');
        }

        try {
            $analysis = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new UnexpectedValueException('Gemini APIが不正なJSONを返しました。');
        }

        if (! is_array($analysis)
            || ! isset($analysis['summary'])
            || ! is_string($analysis['summary'])
            || trim($analysis['summary']) === ''
            || Str::length($analysis['summary']) > 1000
            || ! isset($analysis['issues'])
            || ! is_array($analysis['issues'])
            || ! array_is_list($analysis['issues'])
            || ! isset($analysis['improvement_suggestions'])
            || ! is_array($analysis['improvement_suggestions'])
            || ! array_is_list($analysis['improvement_suggestions'])) {
            throw new UnexpectedValueException('Gemini APIの分析結果の形式が正しくありません。');
        }

        foreach (['issues', 'improvement_suggestions'] as $field) {
            if (count($analysis[$field]) > self::MAX_LIST_ITEMS) {
                throw new UnexpectedValueException('Gemini APIの分析結果の形式が正しくありません。');
            }

            foreach ($analysis[$field] as $item) {
                if (! is_string($item) || trim($item) === '' || Str::length($item) > 400) {
                    throw new UnexpectedValueException('Gemini APIの分析結果の形式が正しくありません。');
                }
            }
        }

        $result = [
            'summary' => trim($analysis['summary']),
            'issues' => array_map('trim', $analysis['issues']),
            'improvement_suggestions' => array_map('trim', $analysis['improvement_suggestions']),
        ];
        app(GeminiIpQuota::class)->markValidated();

        return $result;
    }
}
