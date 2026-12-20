<?php

namespace App\Livewire;

use App\Enums\TaskStatus;
use App\Models\Activity;
use App\Models\Project;
use App\Models\Task;
use App\Tracking\DailyBoard;
use App\Tracking\WorkClock;
use App\Tracking\WorkDayService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('実績入力')]
class DailyTracker extends Component
{
    public string $selectedDate = '';

    public bool $showStartPanel = false;

    public string $selectedProjectId = '';

    public string $selectedTaskId = '';

    public string $memo = '';

    public string $newTaskName = '';

    private DailyBoard $dailyBoard;

    private WorkDayService $workDay;

    public function boot(DailyBoard $dailyBoard, WorkDayService $workDay): void
    {
        $this->dailyBoard = $dailyBoard;
        $this->workDay = $workDay;
    }

    public function mount(WorkClock $clock): void
    {
        $this->selectedDate = $clock->today()->toDateString();
    }

    public function previousDay(): void
    {
        $this->selectedDate = CarbonImmutable::parse($this->selectedDate)->subDay()->toDateString();
    }

    public function nextDay(): void
    {
        $this->selectedDate = CarbonImmutable::parse($this->selectedDate)->addDay()->toDateString();
    }

    public function goToday(WorkClock $clock): void
    {
        $this->selectedDate = $clock->today()->toDateString();
    }

    public function openStartPanel(WorkDayService $workDay): void
    {
        $this->showStartPanel = true;
        $this->memo = '';
        $this->newTaskName = '';
        $this->selectedTaskId = '';

        $suggested = $this->suggestedProjectId($workDay);
        $this->selectedProjectId = $suggested ?? '';
    }

    public function closeStartPanel(): void
    {
        $this->showStartPanel = false;
    }

    public function updatedSelectedProjectId(): void
    {
        $this->selectedTaskId = '';
    }

    public function startSelected(WorkDayService $workDay): void
    {
        $task = Task::query()->with('project')->find($this->selectedTaskId);

        if ($task === null || $task->project === null || $task->project->unused || ! $task->status->isChoosable()) {
            $this->addError('selectedTaskId', '開始するタスクを選んでください。');

            return;
        }

        $entry = $workDay->startTask($task, $this->memo);
        $this->selectedDate = $entry->work_date->toDateString();
        $this->showStartPanel = false;
        unset($this->board);
    }

    public function startActivity(string $activityId, WorkDayService $workDay): void
    {
        $project = Project::query()->find($this->selectedProjectId);
        $activity = Activity::query()->find($activityId);

        if ($project === null || $project->unused || $activity === null || $activity->unused) {
            $this->addError('selectedProjectId', '案件と共通項目を選んでください。');

            return;
        }

        $entry = $workDay->startActivity($project, $activity, $this->memo);
        $this->selectedDate = $entry->work_date->toDateString();
        $this->showStartPanel = false;
        unset($this->board);
    }

    public function addTaskAndSelect(): void
    {
        $this->validate([
            'selectedProjectId' => ['required', 'exists:projects,id'],
            'newTaskName' => ['required', 'string', 'max:255'],
        ], [
            'selectedProjectId.required' => '案件を選んでください。',
            'newTaskName.required' => 'タスク名を入力してください。',
        ]);

        $project = Project::query()->findOrFail($this->selectedProjectId);
        $nextOrder = (int) Task::query()->where('project_id', $project->id)->max('display_order') + 1;

        $task = Task::query()->create([
            'project_id' => $project->id,
            'name' => trim($this->newTaskName),
            'planned_minutes' => null,
            'display_order' => $nextOrder,
            'status' => TaskStatus::InProgress,
        ]);

        $this->selectedTaskId = $task->id;
        $this->newTaskName = '';
        unset($this->choosableTasks);
    }

    public function startBreak(WorkDayService $workDay): void
    {
        $entry = $workDay->startBreak();
        $this->selectedDate = $entry->work_date->toDateString();
        unset($this->board);
    }

    public function endWork(WorkDayService $workDay, WorkClock $clock): void
    {
        $openWorkDate = $workDay->openWorkDate();
        $workDay->endWorkDay();

        if ($openWorkDate !== null) {
            $this->selectedDate = $openWorkDate->toDateString();
        } else {
            $this->selectedDate = $clock->today()->toDateString();
        }

        unset($this->board);
    }

    public function refreshClock(): void
    {
        unset($this->board);
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function board(): array
    {
        return $this->dailyBoard->forDate(CarbonImmutable::parse($this->selectedDate)->startOfDay());
    }

    /**
     * @return list<Project>
     */
    #[Computed]
    public function choosableProjects(): array
    {
        return Project::query()
            ->where('unused', false)
            ->orderBy('display_order')
            ->orderBy('id')
            ->get()
            ->all();
    }

    /**
     * @return list<Task>
     */
    #[Computed]
    public function choosableTasks(): array
    {
        if ($this->selectedProjectId === '') {
            return [];
        }

        $runningTaskId = $this->workDay->openEntry()?->task_id;

        return Task::query()
            ->where('project_id', $this->selectedProjectId)
            ->whereIn('status', [TaskStatus::InProgress->value, TaskStatus::NotStarted->value])
            ->when($runningTaskId !== null, fn ($query) => $query->where('id', '!=', $runningTaskId))
            ->orderBy('display_order')
            ->orderBy('id')
            ->get()
            ->all();
    }

    /**
     * @return list<Activity>
     */
    #[Computed]
    public function choosableActivities(): array
    {
        return Activity::query()
            ->where('unused', false)
            ->orderBy('display_order')
            ->orderBy('id')
            ->get()
            ->all();
    }

    public function render(): View
    {
        return view('livewire.daily-tracker');
    }

    private function suggestedProjectId(WorkDayService $workDay): ?string
    {
        $open = $workDay->openEntry();

        if ($open?->project_id !== null) {
            return $open->project_id;
        }

        if ($open?->task?->project_id !== null) {
            return $open->task->project_id;
        }

        return Project::query()
            ->where('unused', false)
            ->orderBy('display_order')
            ->orderBy('id')
            ->value('id');
    }
}
