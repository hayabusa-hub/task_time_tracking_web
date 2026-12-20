<?php

namespace Tests\Unit;

use App\Tracking\TimeFormatter;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TimeFormatterTest extends TestCase
{
    public function test_empty_planned_text_means_unset(): void
    {
        $parsed = (new TimeFormatter)->parsePlanned('  ');

        $this->assertNull($parsed['minutes']);
        $this->assertNull($parsed['error']);
    }

    #[DataProvider('plannedTexts')]
    public function test_planned_text_parses_to_minutes(string $text, int $minutes): void
    {
        $parsed = (new TimeFormatter)->parsePlanned($text);

        $this->assertSame($minutes, $parsed['minutes']);
        $this->assertNull($parsed['error']);
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function plannedTexts(): array
    {
        return [
            'five hours' => ['5:00', 300],
            'half hour' => ['0:30', 30],
            'max hours' => ['999:59', 59999],
        ];
    }

    public function test_invalid_planned_text_returns_an_error(): void
    {
        $parsed = (new TimeFormatter)->parsePlanned('5時間');

        $this->assertNull($parsed['minutes']);
        $this->assertSame('予定は 5:00 のように入力してください。', $parsed['error']);
    }

    public function test_clock_value_uses_hour_and_minute(): void
    {
        $value = (new TimeFormatter)->clockValue(CarbonImmutable::parse('2026-12-20 09:15:00'));

        $this->assertSame('09:15', $value);
    }

    public function test_clock_text_can_be_placed_on_the_work_date(): void
    {
        $at = (new TimeFormatter)->at(CarbonImmutable::parse('2026-12-20'), '09:15', false);

        $this->assertSame('2026-12-20 09:15:00', $at?->format('Y-m-d H:i:s'));
    }

    public function test_clock_text_can_be_placed_on_the_next_day(): void
    {
        $at = (new TimeFormatter)->at(CarbonImmutable::parse('2026-12-20'), '00:45', true);

        $this->assertSame('2026-12-21 00:45:00', $at?->format('Y-m-d H:i:s'));
    }

    public function test_round_text_parses_to_minutes(): void
    {
        $parsed = (new TimeFormatter)->parseRound('10:30');

        $this->assertSame(630, $parsed['minutes']);
        $this->assertNull($parsed['error']);
    }

    public function test_empty_round_text_clears_the_value(): void
    {
        $parsed = (new TimeFormatter)->parseRound('  ');

        $this->assertNull($parsed['minutes']);
        $this->assertNull($parsed['error']);
    }

    public function test_invalid_clock_text_is_rejected(): void
    {
        $at = (new TimeFormatter)->at(CarbonImmutable::parse('2026-12-20'), '9時15分', false);

        $this->assertNull($at);
    }
}
