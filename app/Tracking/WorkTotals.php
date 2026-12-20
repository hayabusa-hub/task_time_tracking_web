<?php

namespace App\Tracking;

use App\Models\Activity;
use App\Models\Project;
use App\Models\ProjectRound;
use App\Models\Task;
use App\Models\TimeEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class WorkTotals
{
    public const STANDARD_DAY_MINUTES = 8 * 60;

    public function __construct(
        private WorkClock $clock,
        private IntervalCalculator $calculator,
        private TimeFormatter $formatter,
    ) {}

    public function overtimeMinutes(int $minutes): int
    {
        return $minutes > self::STANDARD_DAY_MINUTES ? $minutes - self::STANDARD_DAY_MINUTES : 0;
    }

    public function projectIdOf(TimeEntry $entry): ?string
    {
        if ($entry->is_break) {
            return null;
        }

        if ($entry->project_id !== null && $entry->project !== null) {
            return $entry->project_id;
        }

        if ($entry->activity_name !== '') {
            return null;
        }

        return $entry->task?->project_id;
    }

    /**
     * @param  Collection<int, TimeEntry>  $entries
     * @return array{
     *     projects: list<array{id: string, name: string, actual: string, rounded: string, actual_minutes: int, rounded_minutes: int}>,
     *     actual_work_total: string,
     *     round_work_total: string,
     *     actual_overtime: string,
     *     round_overtime: string
     * }
     */
    public function forDay(CarbonImmutable $date, Collection $entries): array
    {
        $now = $this->clock->nowMinute();
        $actualMinutes = [];

        foreach ($entries as $entry) {
            $projectId = $this->projectIdOf($entry);
            $length = $this->calculator->lengthMinutes($entry, $now);

            if ($projectId === null || $length === null) {
                continue;
            }

            $actualMinutes[$projectId] = ($actualMinutes[$projectId] ?? 0) + $length;
        }

        $savedRounds = ProjectRound::query()
            ->whereDate('work_date', $date->toDateString())
            ->get()
            ->keyBy('project_id');

        $projects = Project::query()
            ->orderBy('display_order')
            ->orderBy('id')
            ->get()
            ->filter(fn (Project $project): bool => isset($actualMinutes[$project->id]) || $savedRounds->has($project->id));

        $rows = [];
        $actualTotal = 0;
        $roundTotal = 0;

        foreach ($projects as $project) {
            $actual = $actualMinutes[$project->id] ?? 0;
            $rounded = $savedRounds->has($project->id)
                ? (int) $savedRounds->get($project->id)->rounded_minutes
                : $actual;
            $actualTotal += $actual;
            $roundTotal += $rounded;
            $rows[] = [
                'id' => $project->id,
                'name' => $project->name,
                'actual' => $this->formatter->duration($actual),
                'rounded' => $this->formatter->duration($rounded),
                'actual_minutes' => $actual,
                'rounded_minutes' => $rounded,
            ];
        }

        return [
            'projects' => $rows,
            'actual_work_total' => $this->formatter->duration($actualTotal),
            'round_work_total' => $rows === [] ? '' : $this->formatter->duration($roundTotal),
            'actual_overtime' => $this->formatter->duration($this->overtimeMinutes($actualTotal)),
            'round_overtime' => $rows === [] ? '' : $this->formatter->duration($this->overtimeMinutes($roundTotal)),
        ];
    }

    /**
     * @return array{
     *     month: string,
     *     month_text: string,
     *     lines: list<array{id: string, name: string, actual: string, rounded: string}>,
     *     actual_total: string,
     *     round_total: string,
     *     actual_overtime: string,
     *     round_overtime: string
     * }
     */
    public function forMonth(CarbonImmutable $month): array
    {
        [$start, $end, $entries, $projects, $savedRounds] = $this->monthSources($month);
        $now = $this->clock->nowMinute();
        $actualByProject = [];
        $actualByDay = [];
        $actualByProjectDay = [];

        foreach ($entries as $entry) {
            $projectId = $this->projectIdOf($entry);
            $length = $this->calculator->lengthMinutes($entry, $now);

            if ($projectId === null || $length === null) {
                continue;
            }

            $day = $entry->work_date->toDateString();
            $actualByProject[$projectId] = ($actualByProject[$projectId] ?? 0) + $length;
            $actualByDay[$day] = ($actualByDay[$day] ?? 0) + $length;
            $actualByProjectDay[$day][$projectId] = ($actualByProjectDay[$day][$projectId] ?? 0) + $length;
        }

        $savedByProjectDay = [];
        foreach ($savedRounds as $round) {
            $savedByProjectDay[$round->work_date->toDateString()][$round->project_id] = (int) $round->rounded_minutes;
        }

        $roundByProject = [];
        $roundByDay = [];
        $days = array_unique([
            ...array_keys($actualByProjectDay),
            ...array_keys($savedByProjectDay),
        ]);

        foreach ($days as $day) {
            $daySum = 0;
            foreach ($projects as $project) {
                $amount = $this->effectiveRound($day, $project->id, $savedByProjectDay, $actualByProjectDay);
                if ($amount === null) {
                    continue;
                }

                $daySum += $amount;
                $roundByProject[$project->id] = ($roundByProject[$project->id] ?? 0) + $amount;
            }

            $roundByDay[$day] = $daySum;
        }

        $lines = [];
        $actualTotal = 0;
        $roundTotal = 0;

        foreach ($projects as $project) {
            $hasActual = isset($actualByProject[$project->id]);
            $hasRound = isset($roundByProject[$project->id]);

            if (! $hasActual && ! $hasRound) {
                continue;
            }

            $actual = $actualByProject[$project->id] ?? 0;
            $rounded = $roundByProject[$project->id] ?? 0;
            $actualTotal += $hasActual ? $actual : 0;
            $roundTotal += $hasRound ? $rounded : 0;
            $lines[] = [
                'id' => $project->id,
                'name' => $project->name,
                'actual' => $this->formatter->duration($actual),
                'rounded' => $this->formatter->duration($rounded),
            ];
        }

        $actualOvertime = 0;
        foreach ($actualByDay as $dayTotal) {
            $actualOvertime += $this->overtimeMinutes($dayTotal);
        }

        $roundOvertime = 0;
        foreach ($roundByDay as $dayTotal) {
            $roundOvertime += $this->overtimeMinutes($dayTotal);
        }

        return [
            'month' => $start->format('Y-m'),
            'month_text' => $start->format('Y年n月'),
            'lines' => $lines,
            'actual_total' => $lines === [] ? '' : $this->formatter->duration($actualTotal),
            'round_total' => $lines === [] ? '' : $this->formatter->duration($roundTotal),
            'actual_overtime' => $lines === [] ? '' : $this->formatter->duration($actualOvertime),
            'round_overtime' => $lines === [] ? '' : $this->formatter->duration($roundOvertime),
        ];
    }

    /**
     * @return array{
     *     month: string,
     *     month_text: string,
     *     projects: list<array{id: string, name: string}>,
     *     rows: list<array{date: string, is_total: bool, cells: list<array{actual: string, rounded: string}>}>
     * }
     */
    public function monthDays(CarbonImmutable $month): array
    {
        [, , $entries, $projects, $savedRounds] = $this->monthSources($month);
        $now = $this->clock->nowMinute();
        $actualByProjectDay = [];

        foreach ($entries as $entry) {
            $projectId = $this->projectIdOf($entry);
            $length = $this->calculator->lengthMinutes($entry, $now);

            if ($projectId === null || $length === null) {
                continue;
            }

            $day = $entry->work_date->toDateString();
            $actualByProjectDay[$day][$projectId] = ($actualByProjectDay[$day][$projectId] ?? 0) + $length;
        }

        $savedByProjectDay = [];
        foreach ($savedRounds as $round) {
            $savedByProjectDay[$round->work_date->toDateString()][$round->project_id] = (int) $round->rounded_minutes;
        }

        $days = array_keys($actualByProjectDay);
        sort($days);
        $visibleProjects = $projects
            ->filter(function (Project $project) use ($days, $actualByProjectDay, $savedByProjectDay): bool {
                foreach ($days as $day) {
                    if (isset($actualByProjectDay[$day][$project->id]) || isset($savedByProjectDay[$day][$project->id])) {
                        return true;
                    }
                }

                return false;
            })
            ->values();

        $actualSums = array_fill(0, $visibleProjects->count(), 0);
        $roundSums = array_fill(0, $visibleProjects->count(), 0);
        $rows = [];

        foreach ($days as $day) {
            $cells = [];
            foreach ($visibleProjects as $index => $project) {
                $hasActual = isset($actualByProjectDay[$day][$project->id]);
                $hasSaved = isset($savedByProjectDay[$day][$project->id]);

                if (! $hasActual && ! $hasSaved) {
                    $cells[] = ['actual' => '', 'rounded' => ''];

                    continue;
                }

                $actual = $actualByProjectDay[$day][$project->id] ?? 0;
                $rounded = $hasSaved ? $savedByProjectDay[$day][$project->id] : $actual;
                $actualSums[$index] += $actual;
                $roundSums[$index] += $rounded;
                $cells[] = [
                    'actual' => $this->formatter->duration($actual),
                    'rounded' => $this->formatter->duration($rounded),
                ];
            }

            $rows[] = [
                'date' => $this->formatter->dateWithWeekday(CarbonImmutable::parse($day)),
                'is_total' => false,
                'cells' => $cells,
            ];
        }

        if ($rows !== []) {
            $totalCells = [];
            foreach ($visibleProjects as $index => $project) {
                $totalCells[] = [
                    'actual' => $this->formatter->duration($actualSums[$index]),
                    'rounded' => $this->formatter->duration($roundSums[$index]),
                ];
            }

            $rows[] = [
                'date' => '稼働',
                'is_total' => true,
                'cells' => $totalCells,
            ];
        }

        return [
            'month' => $month->startOfMonth()->format('Y-m'),
            'month_text' => $month->startOfMonth()->format('Y年n月'),
            'projects' => $visibleProjects->map(fn (Project $project): array => [
                'id' => $project->id,
                'name' => $project->name,
            ])->all(),
            'rows' => $rows,
        ];
    }

    /**
     * @return array{
     *     summary: list<array{name: string, duration: string}>,
     *     rows: list<array<string, mixed>>,
     *     total: string
     * }
     */
    public function projectMonth(CarbonImmutable $month, Project $project): array
    {
        [$start, $end] = $this->monthBounds($month);
        $entries = $this->monthEntries($start, $end)
            ->filter(fn (TimeEntry $entry): bool => $this->projectIdOf($entry) === $project->id)
            ->values();
        $now = $this->clock->nowMinute();
        $activities = Activity::query()->get()->keyBy('name');
        $tasks = Task::query()->where('project_id', $project->id)->get()->keyBy('id');
        $totals = [];

        foreach ($entries as $entry) {
            $length = $this->calculator->lengthMinutes($entry, $now);

            if ($length === null) {
                continue;
            }

            if ($entry->activity_name !== '') {
                $key = 'activity:'.$entry->activity_name;
                $activity = $activities->get($entry->activity_name);
                $totals[$key] = [
                    'name' => $entry->activity_name,
                    'minutes' => ($totals[$key]['minutes'] ?? 0) + $length,
                    'is_activity' => true,
                    'order' => $activity?->display_order ?? PHP_INT_MAX,
                ];

                continue;
            }

            $task = $entry->task_id === null ? null : $tasks->get($entry->task_id);
            $key = 'task:'.($entry->task_id ?? '');
            $totals[$key] = [
                'name' => $task?->name ?? '（不明なタスク）',
                'minutes' => ($totals[$key]['minutes'] ?? 0) + $length,
                'is_activity' => false,
                'order' => $task?->display_order ?? PHP_INT_MAX,
            ];
        }

        $summary = collect($totals)
            ->sortBy([
                ['minutes', 'desc'],
                ['is_activity', 'asc'],
                ['order', 'asc'],
                ['name', 'asc'],
            ])
            ->map(fn (array $item): array => [
                'name' => $item['name'],
                'duration' => $this->formatter->duration($item['minutes']),
            ])
            ->values()
            ->all();

        $rows = [];
        $total = 0;

        foreach ($entries as $entry) {
            $length = $this->calculator->lengthMinutes($entry, $now);
            if ($length !== null) {
                $total += $length;
            }

            $rows[] = $this->entryRow($entry, $length, true);
        }

        return [
            'summary' => $summary,
            'rows' => $rows,
            'total' => $this->formatter->duration($total),
        ];
    }

    /**
     * @return array{rows: list<array<string, mixed>>, total: string}
     */
    public function taskHistory(Task $task): array
    {
        $entries = TimeEntry::query()
            ->where('task_id', $task->id)
            ->where('is_break', false)
            ->orderBy('work_date')
            ->orderBy('started_at')
            ->orderBy('id')
            ->get();
        $now = $this->clock->nowMinute();
        $rows = [];
        $total = 0;

        foreach ($entries as $entry) {
            $length = $this->calculator->lengthMinutes($entry, $now);
            if ($length !== null) {
                $total += $length;
            }

            $rows[] = $this->entryRow($entry, $length, false);
        }

        return [
            'rows' => $rows,
            'total' => $this->formatter->duration($total),
        ];
    }

    /**
     * @param  Collection<int, Task>  $tasks
     * @return array<string, array{total: string, month: string, first_worked: string, last_worked: string, total_minutes: int}>
     */
    public function taskSummaries(Collection $tasks): array
    {
        if ($tasks->isEmpty()) {
            return [];
        }

        $entries = TimeEntry::query()
            ->whereIn('task_id', $tasks->pluck('id'))
            ->where('is_break', false)
            ->get()
            ->groupBy('task_id');
        $now = $this->clock->nowMinute();
        $month = $this->clock->today()->format('Y-m');
        $summaries = [];

        foreach ($tasks as $task) {
            $taskEntries = $entries->get($task->id, collect());
            $total = 0;
            $monthTotal = 0;
            $first = null;
            $last = null;

            foreach ($taskEntries as $entry) {
                $day = $entry->work_date->toDateString();
                $first = $first === null || $day < $first ? $day : $first;
                $last = $last === null || $day > $last ? $day : $last;
                $length = $this->calculator->lengthMinutes($entry, $now);

                if ($length === null) {
                    continue;
                }

                $total += $length;
                if ($entry->work_date->format('Y-m') === $month) {
                    $monthTotal += $length;
                }
            }

            $summaries[$task->id] = [
                'total' => $this->formatter->duration($total),
                'month' => $this->formatter->duration($monthTotal),
                'first_worked' => $first === null ? '' : $this->formatter->date(CarbonImmutable::parse($first)),
                'last_worked' => $last === null ? '' : $this->formatter->date(CarbonImmutable::parse($last)),
                'total_minutes' => $total,
            ];
        }

        return $summaries;
    }

    /**
     * @return array{
     *     name: string,
     *     project: string,
     *     status: string,
     *     planned: string,
     *     total: string,
     *     month: string,
     *     remaining: string,
     *     remaining_over: bool,
     *     first_worked: string,
     *     last_worked: string
     * }
     */
    public function taskDetail(Task $task): array
    {
        $summary = $this->taskSummaries(collect([$task->loadMissing('project')]))[$task->id];
        $planned = $task->planned_minutes;
        $remaining = $planned === null ? null : $planned - $summary['total_minutes'];

        return [
            'name' => $task->name,
            'project' => $task->project?->name ?? '',
            'status' => $task->status->value,
            'planned' => $planned === null ? '未設定' : $this->formatter->duration($planned),
            'total' => $summary['total'],
            'month' => $summary['month'],
            'remaining' => $remaining === null ? '未設定' : $this->formatter->duration($remaining),
            'remaining_over' => $remaining !== null && $remaining < 0,
            'first_worked' => $summary['first_worked'],
            'last_worked' => $summary['last_worked'],
        ];
    }

    /**
     * @param  array<string, array<string, int>>  $saved
     * @param  array<string, array<string, int>>  $actual
     */
    private function effectiveRound(string $day, string $projectId, array $saved, array $actual): ?int
    {
        if (isset($saved[$day][$projectId])) {
            return $saved[$day][$projectId];
        }

        return $actual[$day][$projectId] ?? null;
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function monthBounds(CarbonImmutable $month): array
    {
        $start = $month->startOfMonth();

        return [$start, $start->addMonth()];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: Collection<int, TimeEntry>, 3: Collection<int, Project>, 4: Collection<int, ProjectRound>}
     */
    private function monthSources(CarbonImmutable $month): array
    {
        [$start, $end] = $this->monthBounds($month);

        return [
            $start,
            $end,
            $this->monthEntries($start, $end),
            Project::query()->orderBy('display_order')->orderBy('id')->get(),
            ProjectRound::query()
                ->where('work_date', '>=', $start->toDateString())
                ->where('work_date', '<', $end->toDateString())
                ->get(),
        ];
    }

    /**
     * @return Collection<int, TimeEntry>
     */
    private function monthEntries(CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        return TimeEntry::query()
            ->with(['task', 'project'])
            ->where('work_date', '>=', $start->toDateString())
            ->where('work_date', '<', $end->toDateString())
            ->orderBy('work_date')
            ->orderBy('started_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    private function entryRow(TimeEntry $entry, ?int $length, bool $withContent): array
    {
        $row = [
            'id' => $entry->id,
            'date' => $this->formatter->date($entry->work_date),
            'start' => $this->calculator->clockText($entry->started_at, $entry->work_date),
            'end' => $entry->ended_at === null ? '' : $this->calculator->clockText($entry->ended_at, $entry->work_date),
            'duration' => $length === null ? '' : $this->formatter->duration($length),
            'memo' => $entry->memo,
            'is_open' => $entry->ended_at === null && ! $entry->is_break,
        ];

        if ($withContent) {
            $row['content'] = $this->content($entry);
        }

        return $row;
    }

    private function content(TimeEntry $entry): string
    {
        if ($entry->is_break) {
            return '休憩';
        }

        if ($entry->activity_name !== '') {
            $projectName = $entry->project?->name ?? '';

            return $projectName === '' ? $entry->activity_name : $projectName.'の'.$entry->activity_name;
        }

        return $entry->task?->name ?? '（不明なタスク）';
    }
}
