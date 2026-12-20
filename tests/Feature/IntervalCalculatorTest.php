<?php

namespace Tests\Feature;

use App\Models\TimeEntry;
use App\Tracking\IntervalCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class IntervalCalculatorTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_closed_entry_length_uses_started_and_ended_datetimes(): void
    {
        $entry = TimeEntry::factory()->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 09:15:00',
            'ended_at' => '2026-12-20 10:45:00',
        ]);

        $minutes = app(IntervalCalculator::class)->lengthMinutes(
            $entry,
            CarbonImmutable::parse('2026-12-20 12:00:00'),
        );

        $this->assertSame(90, $minutes);
    }

    public function test_open_entry_length_uses_the_current_minute(): void
    {
        $entry = TimeEntry::factory()->open()->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 09:15:00',
        ]);

        $minutes = app(IntervalCalculator::class)->lengthMinutes(
            $entry,
            CarbonImmutable::parse('2026-12-20 09:45:00'),
        );

        $this->assertSame(30, $minutes);
    }

    public function test_overnight_clock_text_marks_the_next_day(): void
    {
        $entry = TimeEntry::factory()->create([
            'work_date' => '2026-12-20',
            'started_at' => '2026-12-20 23:30:00',
            'ended_at' => '2026-12-21 01:00:00',
        ]);

        $calculator = app(IntervalCalculator::class);

        $this->assertSame('23:30', $calculator->clockText($entry->started_at, $entry->work_date));
        $this->assertSame('翌 01:00', $calculator->clockText($entry->ended_at, $entry->work_date));
        $this->assertSame(90, $calculator->lengthMinutes($entry, CarbonImmutable::parse('2026-12-21 08:00:00')));
    }
}
