<?php

namespace App\Services;

use App\Exceptions\DemoAiDailyLimitExceeded;
use App\Exceptions\DemoAiUsageStoreUnavailable;
use Carbon\CarbonImmutable;
use Throwable;

class GeminiDailyUsageCounter
{
    private const TIMEZONE = 'Asia/Tokyo';

    public function reserve(): void
    {
        $dailyLimit = config('services.demo_ai.daily_limit');
        if (! is_int($dailyLimit) || $dailyLimit < 1) {
            throw new DemoAiUsageStoreUnavailable('Daily Gemini usage limit is not configured.');
        }

        try {
            $now = CarbonImmutable::now(self::TIMEZONE);
            $day = $now->toDateString();
            $nextDay = $now->addDay()->startOfDay();
            $secondsUntilReset = max(1, (int) $now->diffInSeconds($nextDay)) + 60;
            $dailyKey = 'demo-ai:daily:'.$day;

            $allowed = app(GeminiUsageCounter::class)->hit($dailyKey, $secondsUntilReset, $dailyLimit);
        } catch (Throwable) {
            throw new DemoAiUsageStoreUnavailable('Daily Gemini usage counter is unavailable.');
        }

        if (! $allowed) {
            throw new DemoAiDailyLimitExceeded('Daily Gemini usage limit has been reached.');
        }
    }
}
