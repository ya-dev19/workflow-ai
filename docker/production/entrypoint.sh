#!/bin/sh
set -eu

php /app/docker/production/check-config.php

# Web 起動時のみ接続とカウンター用テーブルを確認する。初期化は行わない。
if [ "${1:-}" = "frankenphp" ]; then
    php /app/docker/production/check-config.php --database
fi

exec "$@"
