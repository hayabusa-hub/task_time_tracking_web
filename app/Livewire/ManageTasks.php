<?php

namespace App\Livewire;

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('タスク管理')]
class ManageTasks extends Component
{
    public string $projectId = '';

    public string $name = '';

    public string $status = '進行中';

    public function mount(): void
    {
        $this->projectId = (string) (Project::query()->orderBy('display_order')->orderBy('id')->value('id') ?? '');
    }

    public function save(): void
    {
        $this->validate([
            'projectId' => ['required', 'exists:projects,id'],
            'name' => ['required', 'string', 'max:255'],
            'status' => ['required', Rule::enum(TaskStatus::class)],
        ], [
            'projectId.required' => '案件を選んでください。',
            'name.required' => 'タスク名を入力してください。',
        ]);

        $nextOrder = (int) Task::query()->where('project_id', $this->projectId)->max('display_order') + 1;

        Task::query()->create([
            'project_id' => $this->projectId,
            'name' => trim($this->name),
            'planned_minutes' => null,
            'display_order' => $nextOrder,
            'status' => $this->status,
        ]);

        $this->reset('name');
        $this->status = TaskStatus::InProgress->value;
    }

    public function render(): View
    {
        return view('livewire.manage-tasks', [
            'projects' => Project::query()->orderBy('display_order')->orderBy('id')->get(),
            'tasks' => Task::query()
                ->with('project')
                ->when($this->projectId !== '', fn ($query) => $query->where('project_id', $this->projectId))
                ->orderBy('display_order')
                ->orderBy('id')
                ->get(),
            'statuses' => TaskStatus::cases(),
        ]);
    }
}
