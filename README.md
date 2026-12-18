# WorkFlow AI

小規模事業者向けの、AIを活用した業務管理・業務改善支援Webアプリです。タスクと日々の作業報告を整理し、報告内容から問題の発見や改善につながる情報をまとめます。ChatGPTとOpenAI Codexを活用して個人開発しました。

## 公開デモ

**公開URL**　[WorkFlow AI を開く](https://workflow-ai-production-d6cd2f7f.up.railway.app)

ログイン不要で、架空のECサイト開発を題材にしたサンプルを操作できます。タスクや作業報告の登録・編集・削除はブラウザのメモリ内に反映されます。DBには保存されず、リロードすると初期状態に戻ります。AI分析にはLaravel経由でGemini APIを使用し、生成結果もDBには保存しません。

アイドル状態からの初回アクセスには、起動のため時間がかかる場合があります。

![概要ダッシュボード](docs/screenshots/dashboard.png)

タスクの進捗と最近の作業報告を概要画面で確認できます。

## 画面紹介

### AI分析

![週次AI分析画面](docs/screenshots/ai-analysis.png)

週間の分析結果とレポートを確認する画面です。

## 主な機能

| 機能 | 内容 |
| --- | --- |
| ダッシュボード | タスクの集計、最近のタスクと作業報告を確認 |
| タスク管理 | 登録・編集・削除、状態変更、優先度・期限の設定と絞り込み |
| 作業報告管理 | 作業日・本文・関連タスクの登録、編集、削除 |
| 個別AI分析 | 作業報告の要約、問題点、改善提案を生成 |
| 週次AI Insights | 今週の報告を横断し、問題傾向、ボトルネック、優先度付き改善案などを分析 |
| 週次レポート | 集計値と報告から週間総括、主な実績、課題、翌週の注力事項を生成 |

## 技術構成

| 技術 | 使用バージョン・用途 |
| --- | --- |
| React / TypeScript | 19.2.3 / 5.9.3 |
| Vite | 6.4.1 |
| PHP / Laravel | PHP 8.5（開発用イメージ 8.5.4）/ Laravel 13（lock: 13.47.0） |
| MySQL | 8.4（開発用イメージ 8.4.4） |
| Gemini API | generateContent、設定上の既定モデル gemini-3.5-flash-lite |
| Docker / Docker Compose | 開発環境の統一と本番イメージのビルド |
| FrankenPHP / Caddy | 本番Webサーバー。FrankenPHP 1.14.1 |
| PHPUnit | 12.5.50 |
| Git / GitHub | バージョン管理・公開先 |
| OpenAI Codex / ChatGPT | 開発工程の支援 |

## システム構成

```mermaid
flowchart LR
    B[ブラウザ / React] -->|HTTP API| L[Laravel]
    L -->|サンプル参照・利用制限| D[(MySQL)]
    L -->|サーバー側から通信| G[Gemini API]
```

開発時はComposeのfrontend・app・dbの3サービスを使用します。ViteがAPIをappへ転送します。本番ではRailway上でReactのビルド成果物をLaravelの公開領域に配置したイメージを動かし、FrankenPHP / Caddyが同一ドメインで配信します。MySQLはRailwayの別サービスで稼働します。

## 設計・実装

- **API分離**　ReactとLaravelをHTTP APIで接続し、画面とデータ処理を分けています。
- **デモの状態管理**　初期データを取得後、タスク・報告の変更とAI結果をReact stateで管理します。ページ移動では保持し、リロードで初期化します。
- **書き込み保護**　公開デモではLaravel側でも業務データの書き込みと旧AI APIを拒否します。デモ用AI APIは受け取った一時データを分析し、結果を保存しません。
- **AI応答**　GeminiにJSON形式を指定し、Laravelで型や件数を検証します。週次集計の数値はLaravel側で計算し、AIは文章生成に利用します。
- **週次データ**　Asia/Tokyoの月曜から日曜を対象にします。デモ初期データの日付をレスポンス上で現在の週へ調整し、元のDBデータは変更しません。
- **利用制限**　個別分析・週次分析・週次レポートで制限を共有します。IP単位の成功・試行回数と全体の日次通信試行を管理し、永続DBの行ロックで同時実行時の予約を保護します。カウンター障害時はAI呼び出しを拒否します。
- **テスト分離**　PHPUnitはSQLiteのメモリDBを強制し、アプリ起動時に接続設定を検証して開発用MySQLへの誤接続を防ぎます。
- **本番構成**　マルチステージビルドでNode.jsや開発用依存関係を実行イメージから除外します。秘密情報は実行時環境変数で渡し、APIキーをReactに配布しません。入力サイズ、応答、タイムアウトにも制限を設けています。

## AIコーディングの活用

ChatGPTで要件整理、技術選定、実装計画を検討し、Codexをコードの調査・変更、テスト作成と実行、問題の切り分けに活用しました。実装後はDockerと隔離DBで動作を確認し、セキュリティ監査で見つかった項目を修正しました。変更範囲や安全上の制約を工程ごとに指定し、結果を確認しながら進めました。

## 検証実績

Stage 4-3-3で以下を確認しました。

- Laravel / PHPUnit　116テスト、806アサーション成功
- React　TypeScript型チェックと本番ビルド成功
- 隔離MySQL　並列リクエスト時の利用枠、再起動後の保持を確認
- 本番Docker　起動、ヘルスチェック、API配信、本文サイズ制限を確認
- セキュリティ監査　所有者確認、設定拒否、CORS、キャッシュ整理などを検証
- 開発用MySQL　検証前後で全12テーブルの内容ハッシュが一致

検証時のGemini通信にはモックを使用しました。

## ローカル開発環境

Docker DesktopとDocker Compose、Gitを用意してください。以下は新規クローン時の手順です。既存DBを使用する場合は、移行・Seeder実行前に内容を確認してください。

1. `<リポジトリURL>` を実際のURLに置き換えて取得し、ルートへ移動します。

   ```powershell
   git clone <リポジトリURL> workflow-ai
   cd workflow-ai
   ```

2. Laravelの環境設定を用意します。既存の `.env` は上書きしないでください。

   ```powershell
   if (!(Test-Path backend/src/.env)) { Copy-Item backend/src/.env.example backend/src/.env }
   ```

   AI機能を使う場合は `backend/src/.env` の `GEMINI_API_KEY` に自身のキーを設定します。キーや `.env` はGitに追加しないでください。DB接続はComposeの環境変数で指定されます。必要ならルートの `.env.example` を参考にローカルのDB設定を用意してください。

3. 起動後、appの依存関係のインストールが完了してから、Laravelのキーを生成し、マイグレーションとサンプル投入を行います。起動状況は `docker compose logs -f app` で確認できます。

   ```powershell
   docker compose up -d --build
   docker compose exec app php artisan key:generate
   docker compose exec app php artisan migrate
   docker compose exec app php artisan db:seed
   ```

4. [http://localhost:15173](http://localhost:15173) を開きます。Laravel APIは [http://localhost:18000](http://localhost:18000) です。MySQLはホストへポートを公開していません。

停止は `docker compose down` を使用します。DBのnamed volumeは保持されます。公開デモと同じ動作をローカルで試す場合は、Laravelの `.env` で `APP_DEMO_MODE=true` を指定してください。

本番イメージの設定・起動手順は [本番コンテナ手順](docker/production/README.md) を参照してください。

## 開発状況

基本機能と本番Docker構成を実装し、Railwayで公開済みです。公開環境で主要機能の動作を確認しました。実ユーザー向けのログイン・認証機能は未実装です。
