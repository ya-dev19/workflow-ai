<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class GeminiIpQuota
{
    private const PENDING_SECONDS = 180;

    public function recordAttempt(string $ipHash, int $limit): bool
    {
        $token = bin2hex(random_bytes(16));

        return $this->update('demo-ai:attempt:'.$ipHash, function (array &$entries) use ($token, $limit): bool {
            if (count($entries) >= $limit) {
                return false;
            }

            $now = CarbonImmutable::now()->timestamp;
            $entries[$token] = ['started' => $now, 'completed' => $now];

            return true;
        });
    }

    public function reserve(string $ipHash, int $limit): ?string
    {
        $token = bin2hex(random_bytes(16));

        return $this->update('demo-ai:success:'.$ipHash, function (array &$entries) use ($token, $limit): ?string {
            if (count($entries) >= $limit) {
                return null;
            }

            $entries[$token] = ['started' => CarbonImmutable::now()->timestamp, 'completed' => null];

            return $token;
        });
    }

    public function finish(string $ipHash, string $token, bool $validated): void
    {
        $this->update('demo-ai:success:'.$ipHash, function (array &$entries) use ($token, $validated): void {
            if (! isset($entries[$token])) {
                throw new RuntimeException('Reservation is unavailable.');
            }

            if ($validated) {
                $entries[$token]['completed'] = CarbonImmutable::now()->timestamp;
            } else {
                unset($entries[$token]);
            }
        });
    }

    public function markValidated(): void
    {
        // HTTP リクエストの属性は入力データから設定できない。
        if (request()->attributes->has('gemini_quota_reserved')) {
            request()->attributes->set('gemini_response_validated', true);
        }
    }

    private function update(string $key, callable $callback): mixed
    {
        $cache = Cache::store('database');
        $store = $cache->getStore();
        $connection = $store->getConnection();
        $table = config('cache.stores.database.table');

        // 初期行を一意キーで作成し、以降の予約と解放を同じ行ロックで直列化する。
        $cache->add($key, [], self::PENDING_SECONDS + 60);

        return $connection->transaction(function () use ($connection, $table, $store, $cache, $key, $callback) {
            $row = $connection->table($table)->where('key', $store->getPrefix().$key)->lockForUpdate()->first();
            if ($row === null) {
                throw new RuntimeException('Usage counter is unavailable.');
            }

            $entries = $cache->get($key);
            if (! is_array($entries)) {
                throw new RuntimeException('Usage counter is unavailable.');
            }

            $now = CarbonImmutable::now()->timestamp;
            foreach ($entries as $token => $entry) {
                if (! is_array($entry) || ! is_int($entry['started'] ?? null)
                    || ! array_key_exists('completed', $entry)
                    || ($entry['completed'] !== null && ! is_int($entry['completed']))) {
                    throw new RuntimeException('Usage counter is invalid.');
                }

                $expired = $entry['completed'] === null
                    ? $entry['started'] <= $now - self::PENDING_SECONDS
                    : $entry['completed'] <= $now - 60;
                if ($expired) {
                    unset($entries[$token]);
                }
            }

            $original = $entries;
            $result = $callback($entries);
            if ($entries !== $original && ! $cache->put($key, $entries, self::PENDING_SECONDS + 60)) {
                throw new RuntimeException('Usage counter could not be saved.');
            }

            return $result;
        }, 3);
    }
}
