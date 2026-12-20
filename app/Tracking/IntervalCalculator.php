<?php

namespace App\Tracking;

use App\Models\TimeEntry;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class IntervalCalculator
{
    public function __construct(private TimeFormatter $formatter) {}

    public function effectiveEnd(TimeEntry $entry, CarbonImmutable $now): ?CarbonImmutable
    {
        if ($entry->ended_at !== null) {
            return CarbonImmutable::parse($entry->ended_at);
        }

        $today = $now->startOfDay();
        $workDate = CarbonImmutable::parse($entry->work_date)->startOfDay();
        $startedAt = CarbonImmutable::parse($entry->started_at);

        if ($today->lt($workDate)) {
            return null;
        }

        $startedNextDay = $startedAt->toDateString() > $workDate->toDateString();

        if ($startedNextDay) {
            if ($today->equalTo($workDate)) {
                return null;
            }

            $mark = $today->equalTo($workDate->addDay())
                ? $now->startOfMinute()
                : $workDate->addDay()->setTime(23, 59);

            return $mark->gt($startedAt) ? $mark : null;
        }

        if ($today->equalTo($workDate)) {
            $mark = $now->startOfMinute();

            return $mark->gt($startedAt) ? $mark : null;
        }

        $later = $today->equalTo($workDate->addDay())
            ? $now->startOfMinute()
            : $workDate->addDay()->setTime(23, 59);

        return $later->gt($startedAt) ? $later : null;
    }

    public function lengthMinutes(TimeEntry $entry, CarbonImmutable $now): ?int
    {
        $end = $this->effectiveEnd($entry, $now);

        if ($end === null) {
            return null;
        }

        $minutes = CarbonImmutable::parse($entry->started_at)->diffInMinutes($end, false);

        return $minutes > 0 ? (int) $minutes : null;
    }

    public function clockText(CarbonInterface $at, CarbonInterface $workDate): string
    {
        return $this->formatter->clock($at, $workDate);
    }
}
