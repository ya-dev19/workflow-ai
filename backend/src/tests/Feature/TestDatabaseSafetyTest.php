<?php

namespace Tests\Feature;

use PDO;
use RuntimeException;
use Tests\Support\TestDatabaseSafety;
use Tests\TestCase;

class TestDatabaseSafetyTest extends TestCase
{
    public function test_effective_configuration_uses_only_in_memory_sqlite(): void
    {
        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertContains(config('database.connections.sqlite.url'), [null, '']);
        $this->assertSame('array', config('cache.default'));
        $this->assertContains('sqlite', PDO::getAvailableDrivers());

        $connection = app('db')->connection();
        $this->assertSame('sqlite', $connection->getDriverName());
        $this->assertSame(':memory:', $connection->getDatabaseName());
        $this->assertSame(1, (int) $connection->selectOne('SELECT 1 AS value')->value);
    }

    public function test_unsafe_configurations_are_rejected_without_connecting(): void
    {
        $database = config('database');
        $cache = config('cache.stores.database');

        $cases = [
            ['local', $database, $cache],
            ['testing', array_replace($database, ['default' => 'mysql']), $cache],
            ['testing', array_replace_recursive($database, ['connections' => ['sqlite' => ['database' => '/tmp/test.sqlite']]]), $cache],
            ['testing', array_replace_recursive($database, ['connections' => ['sqlite' => ['url' => 'mysql://example.invalid/database']]]), $cache],
            ['testing', $database, array_replace($cache, ['connection' => 'mysql'])],
            ['testing', $database, array_replace($cache, ['lock_connection' => 'mysql'])],
        ];

        foreach ($cases as [$environment, $connection, $cacheConfig]) {
            try {
                TestDatabaseSafety::assertSafe($environment, $connection, $cacheConfig);
                $this->fail('危険な接続設定が許可されました。');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('SQLite :memory:', $exception->getMessage());
            }
        }
    }
}
