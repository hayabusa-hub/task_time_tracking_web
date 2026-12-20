<?php

namespace App\Tracking;

use Carbon\CarbonImmutable;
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

    /**
     * @return array{minutes: ?int, error: ?string}
     */
    public function parsePlanned(string $text): array
    {
        $text = trim($text);

        if ($text === '') {
            return ['minutes' => null, 'error' => null];
        }

        if (! preg_match('/^(\d{1,3}):([0-5]\d)$/', $text, $matches)) {
            return ['minutes' => null, 'error' => '予定は 5:00 のように入力してください。'];
        }

        $hours = (int) $matches[1];
        $minutes = (int) $matches[2];

        return ['minutes' => ($hours * 60) + $minutes, 'error' => null];
    }

    public function date(CarbonInterface $date): string
    {
        return $date->format('Y/m/d');
    }

    public function dateWithWeekday(CarbonInterface $date): string
    {
        $weekdays = ['日', '月', '火', '水', '木', '金', '土'];

        return $date->format('Y/m/d').' ('.$weekdays[$date->dayOfWeek].')';
    }

    /**
     * @return array{minutes: ?int, error: ?string}
     */
    public function parseRound(string $text): array
    {
        $text = trim($text);

        if ($text === '') {
            return ['minutes' => null, 'error' => null];
        }

        if (! preg_match('/^(\d+):([0-5]\d)$/', $text, $matches)) {
            return ['minutes' => null, 'error' => '丸めは 5:00 のように入力してください。'];
        }

        return ['minutes' => ((int) $matches[1] * 60) + (int) $matches[2], 'error' => null];
    }

    public function clockValue(CarbonInterface $at): string
    {
        return $at->format('H:i');
    }

    public function at(CarbonInterface $workDate, string $clock, bool $nextDay): ?CarbonImmutable
    {
        $clock = trim($clock);

        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?$/', $clock, $matches) !== 1) {
            return null;
        }

        $date = CarbonImmutable::parse($workDate)->startOfDay();

        if ($nextDay) {
            $date = $date->addDay();
        }

        return $date->setTime((int) $matches[1], (int) $matches[2]);
    }
}
