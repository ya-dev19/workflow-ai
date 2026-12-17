<?php

use App\Exceptions\DemoAiDailyLimitExceeded;
use App\Exceptions\DemoAiUsageStoreUnavailable;
use App\Services\GeminiDailyUsageCounter;
use App\Services\GeminiIpQuota;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

config([
    'database.connections.quota_test' => [
        'driver' => 'sqlite',
        'database' => $argv[1],
        'prefix' => '',
        'foreign_key_constraints' => true,
        'options' => [PDO::ATTR_TIMEOUT => 5],
    ],
    'cache.stores.database.connection' => 'quota_test',
    'cache.stores.database.table' => 'cache',
    'cache.prefix' => 'quota-test-',
    'services.demo_ai.daily_limit' => 3,
]);

$deadline = microtime(true) + 10;
while (! is_file($argv[2]) && microtime(true) < $deadline) {
    usleep(1000);
    clearstatcache(true, $argv[2]);
}
if (! is_file($argv[2])) {
    throw new RuntimeException('Start signal timed out.');
}

try {
    if (($argv[3] ?? 'daily') === 'success') {
        $token = app(GeminiIpQuota::class)->reserve('parallel-test', 3);
        echo $token === null ? 'limited' : 'allowed';
        exit;
    }

    app(GeminiDailyUsageCounter::class)->reserve();
    echo 'allowed';
} catch (DemoAiDailyLimitExceeded) {
    echo 'limited';
} catch (DemoAiUsageStoreUnavailable) {
    echo 'unavailable';
} catch (Throwable) {
    echo 'unavailable';
}
