<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// 接続情報や例外の詳細は出力しない。
try {
    require '/app/vendor/autoload.php';
    $app = require '/app/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    $key = (string) config('app.key');
    $rawKey = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
    $mysql = config('database.connections.mysql');
    $cacheConnection = config('cache.stores.database.connection');
    $lockConnection = config('cache.stores.database.lock_connection');
    $cacheTable = config('cache.stores.database.table');
    $url = parse_url((string) config('app.url'));
    $port = getenv('PORT') ?: '8080';
    // 接続先は環境変数で明示し、Laravel の既定値へのフォールバックを許可しない。
    $db = [];
    foreach (['DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'] as $name) {
        $value = getenv($name);
        if ($value === false || trim($value) === '' || preg_match('/[\x00-\x1F\x7F]/', $value)) {
            throw new RuntimeException('Invalid database configuration.');
        }
        $db[$name] = $value;
    }
    $valid = config('app.env') === 'production'
        && config('app.debug') === false
        && config('app.demo_mode') === true
        && is_string($rawKey) && strlen($rawKey) === 32
        && config('cache.default') === 'database'
        && in_array($cacheConnection, [null, '', 'mysql'], true)
        && in_array($lockConnection, [null, '', 'mysql'], true)
        && is_string($cacheTable) && $cacheTable !== ''
        && config('database.default') === 'mysql'
        && empty($mysql['url'])
        && empty($mysql['unix_socket'])
        && $db['DB_CONNECTION'] === 'mysql'
        && preg_match('/^[a-zA-Z0-9._:-]+$/D', $db['DB_HOST']) === 1
        && ctype_digit($db['DB_PORT']) && (int) $db['DB_PORT'] >= 1 && (int) $db['DB_PORT'] <= 65535
        && preg_match('/^[a-zA-Z0-9._-]+$/D', $db['DB_DATABASE']) === 1
        && preg_match('/^[a-zA-Z0-9._@-]+$/D', $db['DB_USERNAME']) === 1
        && strtolower(trim($db['DB_USERNAME'])) !== 'root'
        && ($mysql['host'] ?? null) === $db['DB_HOST']
        && (string) ($mysql['port'] ?? '') === $db['DB_PORT']
        && ($mysql['database'] ?? null) === $db['DB_DATABASE']
        && ($mysql['username'] ?? null) === $db['DB_USERNAME']
        && ($mysql['password'] ?? null) === $db['DB_PASSWORD']
        && ! empty(config('services.gemini.api_key'))
        && is_array($url) && ($url['scheme'] ?? null) === 'https' && ! empty($url['host'])
        && ctype_digit($port) && (int) $port >= 1024 && (int) $port <= 65535;

    if (! $valid) {
        throw new RuntimeException('Invalid production configuration.');
    }

    if (in_array('--database', $argv, true)) {
        DB::connection()->selectOne('SELECT 1');
        if (! Schema::hasTable($cacheTable)) {
            throw new RuntimeException('Cache table is missing.');
        }
    }
} catch (Throwable $exception) {
    fwrite(STDERR, "Production configuration or database check failed.\n");
    exit(1);
}
