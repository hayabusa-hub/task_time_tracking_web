<?php

namespace Tests\Unit;

use App\Tracking\TimeFormatter;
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
}
