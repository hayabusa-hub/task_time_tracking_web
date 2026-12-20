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
#[Title('日別')]
class MonthDays extends Component
{
    public string $month = '';

    private WorkTotals $totals;

    public function boot(WorkTotals $totals): void
    {
        $this->totals = $totals;
    }

    public function mount(Request $request, WorkClock $clock): void
    {
        $requested = (string) $request->query('month', '');
        $this->month = preg_match('/^\d{4}-\d{2}$/', $requested) === 1
            ? $requested
            : $clock->today()->format('Y-m');
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function table(): array
    {
        return $this->totals->monthDays(CarbonImmutable::parse($this->month.'-01'));
    }

    public function render(): View
    {
        return view('livewire.month-days');
    }
}
