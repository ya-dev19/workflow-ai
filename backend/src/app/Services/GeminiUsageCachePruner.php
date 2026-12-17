<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

class GeminiUsageCachePruner
{
    private const BATCH_SIZE = 50;

    public function maybePrune(): void
    {
        // リクエストの一部だけで期限切れ行を少量ずつ整理する。
        if (random_int(1, 100) === 1) {
            $this->prune();
        }
    }

    public function prune(): int
    {
        $store = Cache::store('database')->getStore();
        $connection = $store->getConnection();
        $table = config('cache.stores.database.table');
        $prefix = $store->getPrefix();
        $prefixes = array_map(fn (string $key): string => $prefix.$key, [
            'demo-ai:attempt:', 'demo-ai:success:', 'demo-ai:daily:',
        ]);
        // 時刻のずれを考慮し、失効から60秒以上経過した行だけを対象にする。
        $cutoff = now()->timestamp - 60;
        $keys = $connection->table($table)
            ->where('expiration', '<=', $cutoff)
            ->where(function ($query) use ($prefixes) {
                foreach ($prefixes as $candidate) {
                    $query->orWhereRaw('substr(`key`, 1, ?) = ?', [strlen($candidate), $candidate]);
                }
            })
            ->orderBy('expiration')
            ->limit(self::BATCH_SIZE * 2)
            ->pluck('key')
            ->filter(function (string $key) use ($prefix): bool {
                $name = substr($key, strlen($prefix));

                return preg_match('/\A(?:demo-ai:(?:attempt|success):[a-f0-9]{64}|demo-ai:daily:\d{4}-\d{2}-\d{2})\z/D', $name) === 1;
            })->take(self::BATCH_SIZE)->values()->all();

        if ($keys === []) {
            return 0;
        }

        // 選択後に別リクエストが更新した行は、削除条件の再確認で保護する。
        return $connection->table($table)->whereIn('key', $keys)
            ->where('expiration', '<=', $cutoff)->delete();
    }
}
