<?php

namespace App\Livewire;

use App\Models\Project;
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
#[Title('案件の月次')]
class MonthProject extends Component
{
    public string $projectId = '';

    public string $month = '';

    private WorkTotals $totals;

    public function boot(WorkTotals $totals): void
    {
        $this->totals = $totals;
    }

    public function mount(Project $project, Request $request, WorkClock $clock): void
    {
        $this->projectId = $project->id;
        $requested = (string) $request->query('month', '');
        $this->month = preg_match('/^\d{4}-\d{2}$/', $requested) === 1
            ? $requested
            : $clock->today()->format('Y-m');
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function report(): array
    {
        $project = Project::query()->findOrFail($this->projectId);

        return [
            'project' => $project->name,
            'month_text' => CarbonImmutable::parse($this->month.'-01')->format('Y年n月'),
            ...$this->totals->projectMonth(CarbonImmutable::parse($this->month.'-01'), $project),
        ];
    }

    public function render(): View
    {
        return view('livewire.month-project');
    }
}
