# 本番コンテナ

`docker build -f Dockerfile.production -t workflow-ai-production .` でビルドします。React のビルドと Composer の依存関係解決は別ステージで行います。

## 実行時設定

ホスティングのシークレット管理機能から `APP_KEY`（32 バイトの Laravel キー）、`GEMINI_API_KEY`、`DB_CONNECTION=mysql`、`DB_HOST`、`DB_PORT`、`DB_DATABASE`、`DB_USERNAME`、`DB_PASSWORD` を明示的に渡してください。DB ユーザーには root 以外の専用ユーザーを指定します。`APP_URL` は公開 HTTPS URL を指定します。`PORT` はホスティング指定値を使用します。必要に応じて `GEMINI_MODEL`、`GEMINI_BASE_URL`、`MYSQL_ATTR_SSL_CA` を設定してください。外部オリジンを許可する場合のみ `CORS_ALLOWED_ORIGINS` にカンマ区切りで指定します。

イメージの既定値は `APP_ENV=production`、`APP_DEBUG=false`、`APP_DEMO_MODE=true`、`CACHE_STORE=database` です。`DB_URL` と `DB_SOCKET` は設定せず、MySQL の接続項目を個別に指定します。DB キャッシュ接続は既定の MySQL を使用してください。秘密情報をビルド引数に渡さないでください。

## 初回準備と起動

本番専用 DB を用意し、接続先を確認したうえで、同じ実行時環境変数を渡した一時コンテナから `php artisan migrate --force` を明示的に実行します。公開用サンプルデータは専用 DB に限って `php artisan db:seed --force` で別途投入します。起動時にマイグレーション、Seeder、キャッシュ削除は実行しません。

ローカルで実行時設定を用意済みの場合は `docker run --rm --env-file <安全に管理した本番用設定ファイル> -p 8080:8080 workflow-ai-production` で起動できます。`PORT` を変更した場合はコンテナ側の公開ポートも合わせてください。

`/` が React、`/api/*` が Laravel、`/up` がヘルスチェックです。HTTPS はホスティング側で終端してください。プロキシ経由の IP 制限は、ホスティングの信頼できるプロキシ範囲と実際のリクエスト経路を確認してから設定してください。
