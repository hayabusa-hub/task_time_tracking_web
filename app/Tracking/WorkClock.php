<?php

namespace App\Tracking;

use Carbon\CarbonImmutable;

class WorkClock
{
    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now(config('app.timezone'));
    }

    public function nowMinute(): CarbonImmutable
    {
        return $this->now()->startOfMinute();
    }

    public function today(): CarbonImmutable
    {
        return $this->now()->startOfDay();
    }
}
