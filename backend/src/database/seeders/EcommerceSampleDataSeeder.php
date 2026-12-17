<?php

namespace Database\Seeders;

use App\Models\Task;
use App\Models\User;
use App\Models\WorkReport;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class EcommerceSampleDataSeeder extends Seeder
{
    private const TIMEZONE = 'Asia/Tokyo';

    public function run(): void
    {
        $user = User::query()->firstOrCreate(
            ['email' => 'test@example.com'],
            [
                'name' => 'Test User',
                'password' => Str::random(48),
            ],
        );

        $weekStart = CarbonImmutable::now(self::TIMEZONE)->startOfWeek(Carbon::MONDAY);
        $tasks = $this->seedTasks($user, $weekStart);

        $this->seedWorkReports($user, $tasks, $weekStart);
    }

    /**
     * @return array<string, Task>
     */
    private function seedTasks(User $user, CarbonImmutable $weekStart): array
    {
        $definitions = [
            [
                'title' => 'DBテーブル設計',
                'description' => 'ユーザー、商品、注文、カートの関係を整理し、主キー・外部キーと検索用インデックスを含むテーブル構成を設計する。',
                'status' => 'completed',
                'priority' => 'high',
                'due_offset' => 0,
            ],
            [
                'title' => 'ユーザー認証API実装',
                'description' => 'ログインに必要な認証APIを実装し、入力値の検証、認証失敗時の応答、トークン発行の流れを整える。',
                'status' => 'completed',
                'priority' => 'high',
                'due_offset' => 1,
            ],
            [
                'title' => '商品一覧API実装',
                'description' => '商品一覧をページ単位で取得するAPIを作成し、商品名・価格・公開状態など画面表示に必要な情報を返す。',
                'status' => 'completed',
                'priority' => 'medium',
                'due_offset' => 2,
            ],
            [
                'title' => '商品検索API実装',
                'description' => 'キーワードとカテゴリを使った商品検索APIを実装し、検索条件が未指定の場合も適切な一覧を返す。',
                'status' => 'completed',
                'priority' => 'high',
                'due_offset' => 3,
            ],
            [
                'title' => 'ログイン画面実装',
                'description' => 'メールアドレスとパスワードを入力するログイン画面を作成し、入力エラーと認証失敗を利用者に分かりやすく表示する。',
                'status' => 'completed',
                'priority' => 'medium',
                'due_offset' => 3,
            ],
            [
                'title' => '商品一覧画面実装',
                'description' => '商品一覧APIと接続する画面を作り、商品カード、ページ切り替え、検索結果の表示を実装する。',
                'status' => 'in_progress',
                'priority' => 'high',
                'due_offset' => 4,
            ],
            [
                'title' => '商品詳細画面実装',
                'description' => '商品画像、価格、説明を表示する詳細画面を作成し、商品IDに応じたAPI取得と読み込み・エラー表示を整える。',
                'status' => 'in_progress',
                'priority' => 'medium',
                'due_offset' => 5,
            ],
            [
                'title' => 'カートAPI実装',
                'description' => '商品をカートへ追加・取得・削除するAPIを実装し、数量や在庫数の整合性を確認する。',
                'status' => 'pending',
                'priority' => 'high',
                'due_offset' => 6,
            ],
            [
                'title' => 'API単体テスト',
                'description' => '認証、商品一覧、検索、カートAPIの正常系と異常系を検証するテストを作成し、回帰確認をできる状態にする。',
                'status' => 'pending',
                'priority' => 'medium',
                'due_offset' => 6,
            ],
        ];

        $tasks = [];
        foreach ($definitions as $definition) {
            $task = Task::query()->updateOrCreate(
                [
                    'user_id' => $user->id,
                    'title' => $definition['title'],
                ],
                [
                    'description' => $definition['description'],
                    'status' => $definition['status'],
                    'priority' => $definition['priority'],
                    'due_date' => $weekStart->addDays($definition['due_offset'])->toDateString(),
                ],
            );

            $tasks[$definition['title']] = $task;
        }

        return $tasks;
    }

    /**
     * @param  array<string, Task>  $tasks
     */
    private function seedWorkReports(User $user, array $tasks, CarbonImmutable $weekStart): void
    {
        $reports = [
            [0, 'DBテーブル設計', 'ECサイトで扱うユーザー、商品、注文のデータを洗い出し、テーブル間の関係を整理しました。商品検索で使う項目も確認し、後から絞り込み条件を追加しやすい構成にしています。'],
            [0, 'DBテーブル設計', 'テーブル定義をレビューし、注文商品を別テーブルで管理する形に調整しました。初版では商品と注文が直接結びついていましたが、明細を分けることで複数商品を含む注文にも対応できるようにしました。'],
            [1, 'ユーザー認証API実装', 'ログインAPIを実装し、メールアドレスとパスワードの検証、認証成功時のトークン発行を追加しました。認証情報が誤っている場合は、内部情報を含めず共通のエラー応答を返すことも確認しています。'],
            [1, 'ユーザー認証API実装', 'ログイン処理を開発環境で確認しました。最初は認証成功後も画面がログイン状態にならず、調査したところフロント側でトークン保存後の状態更新が抜けていたため、画面遷移と認証状態の更新を修正しました。'],
            [2, '商品一覧API実装', '商品一覧APIを作成し、公開中の商品をページ単位で取得できるようにしました。レスポンス項目を画面側と合わせ、商品名・価格・画像URLを一覧で利用できる状態にしています。'],
            [3, '商品検索API実装', '商品名とカテゴリを条件にした検索APIを追加しました。検索語の前後に空白があるケースを確認し、入力を正規化してから検索するようにして、空の検索語では通常の商品一覧を返すようにしました。'],
            [3, '商品検索API実装', '検索結果の表示に時間がかかる問題が発生しました。SQLログを確認すると、一覧表示後に商品ごとのカテゴリを個別取得しており、件数に応じてクエリ数が増えていました。'],
            [3, '商品検索API実装', 'カテゴリ情報を一括取得するようクエリを見直し、検索条件に使う列のインデックスも確認しました。再計測では同じ検索条件で応答時間が短縮し、検索結果が増えてもクエリ数が増えないことを確認できました。'],
            [5, '商品一覧画面実装', 'Reactで商品一覧画面を作成し、商品カードとページ切り替えを実装しました。API接続時に一部の商品画像だけ表示されず、調査の結果、相対URLの組み立てが環境によって異なっていたため、APIから返る画像URLの扱いを統一しました。'],
            [5, '商品一覧画面実装', '検索API接続時にブラウザで通信エラーが発生しました。開発者ツールでリクエスト先とレスポンスを確認し、フロントの検索パラメーター名がAPI仕様と異なっていることを特定して修正しました。'],
            [6, '商品詳細画面実装', '商品詳細画面に商品画像、価格、説明を表示し、商品IDを使って詳細APIを取得する処理を追加しました。存在しない商品IDのときに空画面にならないよう、見つからない場合の案内も用意しました。'],
            [4, 'カートAPI実装', 'カートAPIの追加・取得処理を実装しました。数量が在庫を超えた場合の扱いを確認し、在庫数を超える更新は受け付けず、利用者が理解できるエラーを返すようにしました。'],
            [5, 'API単体テスト', '認証APIと商品一覧APIの単体テストを作成し、成功応答と必須項目不足のケースを確認しました。テスト中に空文字の入力が想定どおり拒否されず、バリデーションルールがnullableになっていたため修正しました。'],
            [5, 'API単体テスト', '商品検索の境界値テストで、カテゴリ未指定時に検索結果が空になる不具合を見つけました。条件組み立て時に未指定値まで絞り込みへ渡していたため、値がある場合だけ検索条件を追加するよう修正しました。'],
            [6, 'API単体テスト', 'カートAPIの在庫不足、存在しない商品、認証なしのケースをテストに追加しました。修正後に関連APIのテストをまとめて実行し、既存の正常系と追加した異常系が通ることを確認しました。'],
        ];

        foreach ($reports as $index => [$dayOffset, $taskTitle, $body]) {
            $sampleId = sprintf('EC-SAMPLE-RPT-%02d', $index + 1);
            $content = '['.$sampleId.'] '.$body;
            $report = WorkReport::query()
                ->where('user_id', $user->id)
                ->where('content', 'like', '['.$sampleId.']%')
                ->first();

            if (! $report) {
                $report = new WorkReport;
                $report->user_id = $user->id;
            }

            $report->fill([
                'task_id' => $tasks[$taskTitle]->id,
                'content' => $content,
                'work_date' => $weekStart->addDays($dayOffset)->toDateString(),
            ]);
            $report->save();
        }
    }
}
