<?php

namespace App\Livewire;

use App\Tracking\WorkClock;
use App\Tracking\WorkTotals;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('月次')]
class MonthOverview extends Component
{
    public string $month = '';

    private WorkTotals $totals;

    private WorkClock $clock;

    public function boot(WorkTotals $totals, WorkClock $clock): void
    {
        $this->totals = $totals;
        $this->clock = $clock;
    }

    public function mount(Request $request, WorkClock $clock): void
    {
        $requested = (string) $request->query('month', '');
        $this->month = preg_match('/^\d{4}-\d{2}$/', $requested) === 1
            ? $requested
            : $clock->today()->format('Y-m');
    }

    public function previousMonth(): void
    {
        $this->month = CarbonImmutable::parse($this->month.'-01')->subMonth()->format('Y-m');
        unset($this->report);
    }

    public function nextMonth(): void
    {
        $this->month = CarbonImmutable::parse($this->month.'-01')->addMonth()->format('Y-m');
        unset($this->report);
    }

    public function thisMonth(): void
    {
        $this->month = $this->clock->today()->format('Y-m');
        unset($this->report);
    }

    #[Computed]
    public function isThisMonth(): bool
    {
        return $this->month === $this->clock->today()->format('Y-m');
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function report(): array
    {
        return $this->totals->forMonth(CarbonImmutable::parse($this->month.'-01'));
    }

    public function render(): View
    {
        return view('livewire.month-overview');
    }
}
