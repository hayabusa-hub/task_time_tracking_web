<?php

namespace App\Tracking;

use Carbon\CarbonInterface;

class TimeFormatter
{
    public function clock(CarbonInterface $at, CarbonInterface $workDate): string
    {
        $prefix = $at->toDateString() > $workDate->toDateString() ? '翌 ' : '';

        return $prefix.$at->format('H:i');
    }

    public function duration(int $minutes): string
    {
        $sign = $minutes < 0 ? '-' : '';
        $minutes = abs($minutes);

        return sprintf('%s%d:%02d', $sign, intdiv($minutes, 60), $minutes % 60);
    }

    public function date(CarbonInterface $date): string
    {
        return $date->format('Y/m/d');
    }
}
