<?php

namespace App\Tracking;

use App\Models\Project;
use App\Models\TimeEntry;
use Carbon\CarbonImmutable;

class DailyBoard
{
    public function __construct(
        private WorkClock $clock,
        private IntervalCalculator $calculator,
        private TimeFormatter $formatter,
        private WorkDayService $workDay,
    ) {}

    /**
     * @return array{
     *     date: string,
     *     date_text: string,
     *     rows: list<array<string, mixed>>,
     *     work_total: string,
     *     break_total: string,
     *     gap_total: string,
     *     project_times: list<array{id: string, name: string, actual: string}>,
     *     actual_work_total: string,
     *     is_running: bool,
     *     is_break_running: bool,
     *     running_name: string,
     *     running_start: string,
     *     running_continued: string,
     *     can_end_work: bool,
     *     start_label: string
     * }
     */
    public function forDate(CarbonImmutable $date): array
    {
        $now = $this->clock->nowMinute();
        $entries = TimeEntry::query()
            ->with(['task.project', 'project', 'activity'])
            ->whereDate('work_date', $date->toDateString())
            ->orderBy('started_at')
            ->orderBy('id')
            ->get();

        $rows = [];
        $workMinutes = 0;
        $breakMinutes = 0;
        $gapMinutes = 0;
        $projectMinutes = [];
        $previousEnd = null;

        foreach ($entries as $entry) {
            $length = $this->calculator->lengthMinutes($entry, $now);
            $startedAt = CarbonImmutable::parse($entry->started_at);

            if ($previousEnd !== null && $previousEnd->lt($startedAt)) {
                $gapLength = (int) $previousEnd->diffInMinutes($startedAt);
                $gapMinutes += $gapLength;
                $rows[] = [
                    'id' => 'gap-'.$previousEnd->format('YmdHi'),
                    'start' => $this->calculator->clockText($previousEnd, $entry->work_date),
                    'end' => $this->calculator->clockText($startedAt, $entry->work_date),
                    'content' => '未記入',
                    'duration' => $this->formatter->duration($gapLength),
                    'memo' => '',
                    'is_break' => false,
                    'is_open' => false,
                    'is_gap' => true,
                    'gap_start' => $previousEnd->toDateTimeString(),
                    'gap_end' => $startedAt->toDateTimeString(),
                    'can_edit_start' => false,
                ];
            }

            $rows[] = [
                'id' => $entry->id,
                'start' => $this->calculator->clockText($entry->started_at, $entry->work_date),
                'end' => $entry->ended_at === null ? '' : $this->calculator->clockText($entry->ended_at, $entry->work_date),
                'content' => $this->content($entry),
                'duration' => $length === null ? '' : $this->formatter->duration($length),
                'memo' => $entry->memo,
                'is_break' => $entry->is_break,
                'is_open' => $entry->isOpen(),
                'is_gap' => false,
                'gap_start' => '',
                'gap_end' => '',
                'can_edit_start' => false,
            ];

            $previousEnd = $entry->ended_at === null ? null : CarbonImmutable::parse($entry->ended_at);

            if ($length === null) {
                continue;
            }

            if ($entry->is_break) {
                $breakMinutes += $length;

                continue;
            }

            $workMinutes += $length;

            $projectId = $this->projectIdOf($entry);
            if ($projectId !== null) {
                $projectMinutes[$projectId] = ($projectMinutes[$projectId] ?? 0) + $length;
            }
        }

        foreach ($rows as $index => $row) {
            if (! $row['is_gap']) {
                $rows[$index]['can_edit_start'] = true;
                break;
            }
        }

        $projects = Project::query()
            ->orderBy('display_order')
            ->orderBy('id')
            ->get()
            ->filter(fn (Project $project): bool => isset($projectMinutes[$project->id]));

        $projectTimes = $projects->map(fn (Project $project): array => [
            'id' => $project->id,
            'name' => $project->name,
            'actual' => $this->formatter->duration($projectMinutes[$project->id]),
        ])->values()->all();

        $open = $this->workDay->openEntry();
        $openWorkDate = $this->workDay->openWorkDate();

        return [
            'date' => $date->toDateString(),
            'date_text' => $this->formatter->date($date),
            'rows' => $rows,
            'work_total' => $this->formatter->duration($workMinutes),
            'break_total' => $this->formatter->duration($breakMinutes),
            'gap_total' => $this->formatter->duration($gapMinutes),
            'project_times' => $projectTimes,
            'actual_work_total' => $this->formatter->duration(array_sum($projectMinutes)),
            'is_running' => $open !== null,
            'is_break_running' => $open?->is_break ?? false,
            'running_name' => $open === null ? '' : $this->content($open),
            'running_start' => $open === null ? '' : $this->calculator->clockText($open->started_at, $open->work_date).'〜',
            'running_continued' => $this->continuedText($open),
            'can_end_work' => $openWorkDate !== null,
            'start_label' => $open === null ? 'タスクを開始' : '終了して次のタスク',
        ];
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

        return $entry->task?->fullName() ?? '（不明なタスク）';
    }

    private function projectIdOf(TimeEntry $entry): ?string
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

    private function continuedText(?TimeEntry $open): string
    {
        if ($open === null) {
            return '';
        }

        $workDate = CarbonImmutable::parse($open->work_date)->startOfDay();

        if ($workDate->equalTo($this->clock->today())) {
            return '';
        }

        return $workDate->format('n月j日').'から継続';
    }
}
