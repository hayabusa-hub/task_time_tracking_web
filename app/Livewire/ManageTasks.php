<?php

namespace App\Livewire;

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use App\Tracking\MasterCatalog;
use App\Tracking\TimeFormatter;
use App\Tracking\WorkTotals;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('タスク管理')]
class ManageTasks extends Component
{
    public string $filterProjectId = '';

    public bool $showCompleted = false;

    public bool $showCreateForm = false;

    public string $projectId = '';

    public string $name = '';

    public string $planned = '';

    public string $status = '未着手';

    public string $editingId = '';

    public string $editProjectId = '';

    public string $editName = '';

    public string $editPlanned = '';

    public string $editStatus = '進行中';

    public string $actionError = '';

    private MasterCatalog $catalog;

    private TimeFormatter $formatter;

    private WorkTotals $totals;

    public function boot(MasterCatalog $catalog, TimeFormatter $formatter, WorkTotals $totals): void
    {
        $this->catalog = $catalog;
        $this->formatter = $formatter;
        $this->totals = $totals;
    }

    public function mount(): void
    {
        $this->projectId = (string) (Project::query()->where('unused', false)->orderBy('display_order')->orderBy('id')->value('id') ?? '');
    }

    public function updatedFilterProjectId(): void
    {
        if ($this->filterProjectId !== '') {
            $this->projectId = $this->filterProjectId;
        }
    }

    public function openCreateForm(): void
    {
        $this->showCreateForm = true;
        $this->cancelEdit();
        $this->actionError = '';
    }

    public function closeCreateForm(): void
    {
        $this->showCreateForm = false;
        $this->reset('name', 'planned');
        $this->status = TaskStatus::NotStarted->value;
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->name = trim($this->name);
        $this->planned = trim($this->planned);
        $this->actionError = '';

        $this->validate([
            'projectId' => ['required', 'exists:projects,id'],
            'name' => ['required', 'string', 'max:255'],
            'status' => ['required', Rule::enum(TaskStatus::class)],
        ], [
            'projectId.required' => '案件を選んでください。',
            'name.required' => 'タスク名を入力してください。',
        ]);

        $plannedMinutes = $this->plannedMinutes($this->planned, 'planned');

        if ($plannedMinutes === false) {
            return;
        }

        $project = Project::query()->findOrFail($this->projectId);
        $this->catalog->createTask($project, $this->name, $plannedMinutes, TaskStatus::from($this->status));

        $this->closeCreateForm();
    }

    public function startEdit(string $taskId): void
    {
        $task = Task::query()->findOrFail($taskId);

        $this->closeCreateForm();

        $this->editingId = $task->id;
        $this->editProjectId = $task->project_id;
        $this->editName = $task->name;
        $this->editPlanned = $task->planned_minutes === null ? '' : $this->formatter->duration($task->planned_minutes);
        $this->editStatus = $task->status->value;
        $this->actionError = '';
        $this->resetValidation();
    }

    public function cancelEdit(): void
    {
        $this->reset(['editingId', 'editProjectId', 'editName', 'editPlanned', 'editStatus']);
        $this->editStatus = TaskStatus::InProgress->value;
        $this->resetValidation();
    }

    public function update(): void
    {
        $this->editName = trim($this->editName);
        $this->editPlanned = trim($this->editPlanned);
        $this->actionError = '';

        $this->validate([
            'editProjectId' => ['required', 'exists:projects,id'],
            'editName' => ['required', 'string', 'max:255'],
            'editStatus' => ['required', Rule::enum(TaskStatus::class)],
        ], [
            'editProjectId.required' => '案件を選んでください。',
            'editName.required' => 'タスク名を入力してください。',
        ]);

        $plannedMinutes = $this->plannedMinutes($this->editPlanned, 'editPlanned');

        if ($plannedMinutes === false) {
            return;
        }

        $task = Task::query()->findOrFail($this->editingId);
        $project = Project::query()->findOrFail($this->editProjectId);
        $this->catalog->updateTask($task, $project, $this->editName, $plannedMinutes, TaskStatus::from($this->editStatus));
        $this->cancelEdit();
    }

    public function delete(string $taskId): void
    {
        $task = Task::query()->findOrFail($taskId);
        $error = $this->catalog->deleteTask($task);

        if ($error !== null) {
            $this->actionError = $error;

            return;
        }

        if ($this->editingId === $taskId) {
            $this->cancelEdit();
        }

        $this->actionError = '';
    }

    public function moveUp(string $taskId): void
    {
        $this->move($taskId, -1);
    }

    public function moveDown(string $taskId): void
    {
        $this->move($taskId, 1);
    }

    public function render(): View
    {
        $tasks = Task::query()
            ->with('project')
            ->select('tasks.*')
            ->join('projects', 'projects.id', '=', 'tasks.project_id')
            ->when($this->filterProjectId !== '', fn ($query) => $query->where('tasks.project_id', $this->filterProjectId))
            ->when(! $this->showCompleted, fn ($query) => $query->where('tasks.status', '!=', TaskStatus::Completed->value))
            ->orderBy('projects.display_order')
            ->orderBy('tasks.display_order')
            ->orderBy('tasks.id')
            ->get();

        $projects = Project::query()->orderBy('display_order')->orderBy('id')->get();
        $keepProjectIds = array_values(array_filter([$this->projectId, $this->editProjectId]));

        return view('livewire.manage-tasks', [
            'projects' => $projects,
            'choiceProjects' => $projects
                ->filter(fn (Project $project): bool => ! $project->unused || in_array((string) $project->id, $keepProjectIds, true))
                ->values(),
            'tasks' => $tasks,
            'summaries' => $this->totals->taskSummaries($tasks),
            'statuses' => TaskStatus::cases(),
            'formatter' => $this->formatter,
        ]);
    }

    private function move(string $taskId, int $direction): void
    {
        $task = Task::query()->findOrFail($taskId);
        $this->catalog->moveTask($task, $direction, $this->showCompleted);
        $this->actionError = '';
    }

    private function plannedMinutes(string $text, string $field): int|false|null
    {
        $parsed = $this->formatter->parsePlanned($text);

        if ($parsed['error'] !== null) {
            $this->addError($field, $parsed['error']);

            return false;
        }

        return $parsed['minutes'];
    }
}
