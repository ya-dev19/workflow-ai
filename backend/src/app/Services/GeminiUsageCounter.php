<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use RuntimeException;

class GeminiUsageCounter
{
    public function hit(string $key, int $seconds, int $limit): bool
    {
        $cache = Cache::store('database');

        // 初回の作成は一意キーで競合を防ぎ、以降はDBの行ロックで加算する。
        if ($cache->add($key, 1, $seconds)) {
            return true;
        }

        $current = $cache->get($key);
        if (! is_int($current)) {
            throw new RuntimeException('Usage counter is unavailable.');
        }
        if ($current >= $limit) {
            return false;
        }

        $count = $cache->increment($key);
        if (! is_int($count)) {
            throw new RuntimeException('Usage counter is unavailable.');
        }

        return $count <= $limit;
    }
}
