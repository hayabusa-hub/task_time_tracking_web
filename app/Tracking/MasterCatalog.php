<?php

namespace App\Tracking;

use App\Enums\TaskStatus;
use App\Models\Activity;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class MasterCatalog
{
    public const PROJECT_DELETE_BLOCKED = 'この案件を使っているタスクか実績があるため、削除できません。';

    public const TASK_DELETE_BLOCKED = 'このタスクの実績があるため、削除できません。状態を未着手、完了、または保留にしてください。';

    public const ACTIVITY_DELETE_BLOCKED = 'この共通項目の実績があるため、削除できません。使用しないにしてください。';

    public function createProject(string $name, bool $unused): Project
    {
        return Project::query()->create([
            'name' => trim($name),
            'display_order' => $this->nextOrder(Project::query()->max('display_order')),
            'unused' => $unused,
        ]);
    }

    public function updateProject(Project $project, string $name, bool $unused): void
    {
        $project->name = trim($name);
        $project->unused = $unused;
        $project->save();
    }

    public function deleteProject(Project $project): ?string
    {
        if ($project->tasks()->exists() || $project->timeEntries()->exists()) {
            return self::PROJECT_DELETE_BLOCKED;
        }

        $project->delete();

        return null;
    }

    public function moveProject(Project $project, int $direction, bool $showUnused): void
    {
        $projects = Project::query()
            ->orderBy('display_order')
            ->orderBy('id')
            ->get();

        $this->move(
            $projects,
            fn (Project $item): bool => $showUnused || ! $item->unused,
            $project->id,
            $direction,
        );
    }

    public function createTask(Project $project, string $name, ?int $plannedMinutes, TaskStatus $status): Task
    {
        return Task::query()->create([
            'project_id' => $project->id,
            'name' => trim($name),
            'planned_minutes' => $plannedMinutes,
            'display_order' => $this->nextOrder(
                Task::query()->where('project_id', $project->id)->max('display_order'),
            ),
            'status' => $status,
        ]);
    }

    public function updateTask(Task $task, Project $project, string $name, ?int $plannedMinutes, TaskStatus $status): void
    {
        if ($task->project_id !== $project->id) {
            $task->display_order = $this->nextOrder(
                Task::query()->where('project_id', $project->id)->max('display_order'),
            );
        }

        $task->project_id = $project->id;
        $task->name = trim($name);
        $task->planned_minutes = $plannedMinutes;
        $task->status = $status;
        $task->save();
    }

    public function deleteTask(Task $task): ?string
    {
        if ($task->timeEntries()->exists()) {
            return self::TASK_DELETE_BLOCKED;
        }

        $task->delete();

        return null;
    }

    public function moveTask(Task $task, int $direction, bool $showCompleted): void
    {
        $tasks = Task::query()
            ->where('project_id', $task->project_id)
            ->orderBy('display_order')
            ->orderBy('id')
            ->get();

        $this->move(
            $tasks,
            fn (Task $item): bool => $showCompleted || $item->status !== TaskStatus::Completed,
            $task->id,
            $direction,
        );
    }

    public function createActivity(string $name, bool $unused): Activity
    {
        return Activity::query()->create([
            'name' => trim($name),
            'display_order' => $this->nextOrder(Activity::query()->max('display_order')),
            'unused' => $unused,
        ]);
    }

    public function updateActivity(Activity $activity, string $name, bool $unused): void
    {
        DB::transaction(function () use ($activity, $name, $unused): void {
            $activity->name = trim($name);
            $activity->unused = $unused;
            $activity->save();

            TimeEntry::query()
                ->where('activity_id', $activity->id)
                ->update(['activity_name' => $activity->name]);
        });
    }

    public function deleteActivity(Activity $activity): ?string
    {
        $used = TimeEntry::query()
            ->where(function ($query) use ($activity): void {
                $query->where('activity_id', $activity->id)
                    ->orWhere(function ($legacy) use ($activity): void {
                        $legacy->whereNull('activity_id')
                            ->where('activity_name', $activity->name);
                    });
            })
            ->exists();

        if ($used) {
            return self::ACTIVITY_DELETE_BLOCKED;
        }

        $activity->delete();

        return null;
    }

    public function moveActivity(Activity $activity, int $direction, bool $showUnused): void
    {
        $activities = Activity::query()
            ->orderBy('display_order')
            ->orderBy('id')
            ->get();

        $this->move(
            $activities,
            fn (Activity $item): bool => $showUnused || ! $item->unused,
            $activity->id,
            $direction,
        );
    }

    private function nextOrder(mixed $maxOrder): int
    {
        return ((int) $maxOrder) + 1;
    }

    /**
     * @template TModel of Model
     *
     * @param  Collection<int, TModel>  $ordered
     * @param  callable(TModel): bool  $isVisible
     */
    private function move(Collection $ordered, callable $isVisible, string $id, int $direction): void
    {
        $visible = $ordered->filter($isVisible)->values();
        $index = $visible->search(fn (Model $item): bool => (string) $item->getKey() === (string) $id);

        if ($index === false) {
            return;
        }

        $target = $index + $direction;

        if ($target < 0 || $target >= $visible->count()) {
            return;
        }

        $neighborId = $visible[$target]->getKey();
        $currentIndex = $ordered->search(fn (Model $item): bool => (string) $item->getKey() === (string) $id);
        $neighborIndex = $ordered->search(fn (Model $item): bool => (string) $item->getKey() === (string) $neighborId);

        if ($currentIndex === false || $neighborIndex === false) {
            return;
        }

        $items = $ordered->all();
        [$items[$currentIndex], $items[$neighborIndex]] = [$items[$neighborIndex], $items[$currentIndex]];

        DB::transaction(function () use ($items): void {
            foreach ($items as $order => $item) {
                $item->display_order = $order + 1;
                $item->save();
            }
        });
    }
}
