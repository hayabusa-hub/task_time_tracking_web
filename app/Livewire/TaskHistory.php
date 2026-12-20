<?php

namespace App\Livewire;

use App\Models\Task;
use App\Tracking\WorkTotals;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('タスクの実績')]
class TaskHistory extends Component
{
    public string $taskId = '';

    private WorkTotals $totals;

    public function boot(WorkTotals $totals): void
    {
        $this->totals = $totals;
    }

    public function mount(Task $task): void
    {
        $this->taskId = $task->id;
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function history(): array
    {
        $task = Task::query()->with('project')->findOrFail($this->taskId);
        $history = $this->totals->taskHistory($task);

        return [
            'title' => $task->fullName(),
            'rows' => $history['rows'],
            'total' => $history['total'],
        ];
    }

    public function render(): View
    {
        return view('livewire.task-history');
    }
}
