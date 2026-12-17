<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\TestDatabaseSafety;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();

        // RefreshDatabase の処理が始まる前に接続設定を検証する。
        TestDatabaseSafety::assertSafe(
            $app->environment(),
            $app['config']->get('database'),
            $app['config']->get('cache.stores.database'),
        );

        return $app;
    }
}
