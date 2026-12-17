<?php

namespace Tests\Support;

use RuntimeException;

final class TestDatabaseSafety
{
    /** @param array<string, mixed> $database
     *  @param array<string, mixed> $databaseCache
     */
    public static function assertSafe(string $environment, array $database, array $databaseCache): void
    {
        $sqlite = $database['connections']['sqlite'] ?? [];
        $cacheConnections = [
            $databaseCache['connection'] ?? null,
            $databaseCache['lock_connection'] ?? null,
        ];
        foreach ($cacheConnections as $connection) {
            if (! in_array($connection, [null, '', 'sqlite'], true)) {
                throw new RuntimeException('テスト用DBは SQLite :memory: と同じ接続に限定されています。');
            }
        }

        if ($environment !== 'testing'
            || ($database['default'] ?? null) !== 'sqlite'
            || ($sqlite['driver'] ?? null) !== 'sqlite'
            || ($sqlite['database'] ?? null) !== ':memory:'
            || ! in_array($sqlite['url'] ?? null, [null, ''], true)) {
            throw new RuntimeException('テスト用DBは testing 環境の SQLite :memory: に限定されています。');
        }
    }
}
