<?php

namespace App\Tracking;

use App\Enums\TaskStatus;
use App\Models\Activity;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class IntervalEditor
{
    public function __construct(
        private WorkClock $clock,
        private IntervalCalculator $calculator,
        private WorkDayService $workDay,
    ) {}

    /**
     * @param  array{is_break: bool, task_id: ?string, project_id: ?string, activity_id: ?string, memo: string}  $work
     */
    public function add(
        CarbonImmutable $workDate,
        CarbonImmutable $startedAt,
        CarbonImmutable $endedAt,
        array $work,
    ): ?string {
        return $this->commitOrRollback(function () use ($workDate, $startedAt, $endedAt, $work): ?string {
            $this->lockDay($workDate);

            $overnightError = $this->overnightAddError($workDate, $startedAt, $endedAt);
            if ($overnightError !== null) {
                return $overnightError;
            }

            $open = $this->workDay->openEntry();
            if ($open !== null && $open->work_date->toDateString() === $workDate->toDateString() && $startedAt->gte($open->started_at)) {
                return '計測中の区間より後には追加できません。先に終了してください。';
            }

            if ($this->overlaps($workDate, $startedAt, $endedAt)) {
                return 'その時刻には、すでに区間があります。';
            }

            $invalid = $this->validateWork($work);
            if ($invalid !== null) {
                return $invalid;
            }

            $entry = new TimeEntry([
                'work_date' => $workDate->toDateString(),
                'started_at' => $startedAt,
                'ended_at' => $endedAt,
                'memo' => trim($work['memo']),
            ]);
            $this->assignWork($entry, $work);
            $entry->save();

            return null;
        });
    }

    /**
     * @param  array{is_break: bool, task_id: ?string, project_id: ?string, activity_id: ?string, memo: string}  $work
     */
    public function update(
        TimeEntry $entry,
        ?CarbonImmutable $startedAt,
        ?CarbonImmutable $endedAt,
        bool $asGap,
        array $work,
    ): ?string {
        return $this->commitOrRollback(function () use ($entry, $startedAt, $endedAt, $asGap, $work): ?string {
            $workDate = CarbonImmutable::parse($entry->work_date)->startOfDay();
            $this->lockDay($workDate);
            $entry->refresh();

            if ($asGap) {
                $entry->delete();

                return null;
            }

            $invalid = $this->validateWork($work);
            if ($invalid !== null) {
                return $invalid;
            }

            $startTime = CarbonImmutable::parse($entry->started_at);
            if ($startedAt !== null) {
                if (! $this->isFirstOfDay($entry)) {
                    return '開始時刻は、最初の区間だけ変更できます。';
                }

                $startTime = $startedAt;
            }

            if ($this->startsNextDay($entry, $workDate)) {
                return $this->updateStartedNextDay($entry, $workDate, $startTime, $endedAt, $work);
            }

            if ($endedAt !== null && $endedAt->toDateString() > $workDate->toDateString()) {
                return $this->updateAcrossMidnight($entry, $workDate, $startTime, $endedAt, $work);
            }

            if ($endedAt === null) {
                if ($entry->ended_at !== null) {
                    return '終了時刻を入力してください。';
                }

                if ($workDate->equalTo($this->clock->today()) && $startTime->gte($this->clock->nowMinute())) {
                    return '開始時刻は、現在時刻より前にしてください。';
                }
            } elseif ($endedAt->lte($startTime)) {
                return '終了時刻は、開始時刻より後にしてください。';
            } else {
                $previousStart = $entry->started_at;
                $entry->started_at = $startTime;
                $error = $this->applyEndAndLinkNext($entry, $endedAt);
                if ($error !== null) {
                    $entry->started_at = $previousStart;

                    return $error;
                }
            }

            $entry->started_at = $startTime;
            $entry->memo = trim($work['memo']);
            $this->assignWork($entry, $work);

            if ($entry->ended_at !== null && $this->overlaps($workDate, CarbonImmutable::parse($entry->started_at), CarbonImmutable::parse($entry->ended_at), $entry->id)) {
                return 'その時刻には、すでに区間があります。';
            }

            $entry->save();

            return null;
        });
    }

    /**
     * @param  array{is_break: bool, task_id: ?string, project_id: ?string, activity_id: ?string, memo: string}  $work
     */
    public function editGap(
        CarbonImmutable $workDate,
        CarbonImmutable $gapStart,
        CarbonImmutable $gapEnd,
        CarbonImmutable $endedAt,
        bool $asGap,
        array $work,
    ): ?string {
        return $this->commitOrRollback(function () use ($workDate, $gapStart, $gapEnd, $endedAt, $asGap, $work): ?string {
            $this->lockDay($workDate);

            if ($endedAt->lte($gapStart)) {
                return '終了時刻は、開始時刻より後にしてください。';
            }

            $memo = trim($work['memo']);
            if ($asGap) {
                if ($memo !== '') {
                    return 'メモを残すには、内容を選んでください。';
                }

                return $this->moveFollowingStart($workDate, $gapStart, $gapEnd, $endedAt);
            }

            $invalid = $this->validateWork($work);
            if ($invalid !== null) {
                return $invalid;
            }

            if (! $endedAt->equalTo($gapEnd)) {
                $next = $this->entryStartingAt($workDate, $gapEnd);
                if ($next === null) {
                    return '終了時刻を変更できません。';
                }

                $error = $this->moveNextStart($next, $endedAt, $gapStart);
                if ($error !== null) {
                    return $error;
                }

                $next->save();
            }

            if ($this->overlaps($workDate, $gapStart, $endedAt)) {
                return 'その時刻には、すでに区間があります。';
            }

            $entry = new TimeEntry([
                'work_date' => $workDate->toDateString(),
                'started_at' => $gapStart,
                'ended_at' => $endedAt,
                'memo' => $memo,
            ]);
            $this->assignWork($entry, $work);
            $entry->save();

            return null;
        });
    }

    public function delete(TimeEntry $entry): void
    {
        $entry->delete();
    }

    public function isFirstOfDay(TimeEntry $entry): bool
    {
        $first = TimeEntry::query()
            ->whereDate('work_date', $entry->work_date)
            ->orderBy('started_at')
            ->orderBy('id')
            ->first();

        return $first?->id === $entry->id;
    }

    /**
     * @param  array{is_break: bool, task_id: ?string, project_id: ?string, activity_id: ?string, memo: string}  $work
     */
    private function updateStartedNextDay(
        TimeEntry $entry,
        CarbonImmutable $workDate,
        CarbonImmutable $startTime,
        ?CarbonImmutable $endedAt,
        array $work,
    ): ?string {
        if ($endedAt === null) {
            if ($entry->ended_at !== null) {
                return '終了時刻を入力してください。';
            }

            if ($this->clock->today()->equalTo($workDate->addDay()) && $startTime->gte($this->clock->nowMinute())) {
                return '開始時刻は、現在時刻より前にしてください。';
            }
        } else {
            if ($endedAt->toDateString() <= $workDate->toDateString()) {
                return 'この区間は翌日に始まっています。終了も翌日にしてください。';
            }

            if ($endedAt->lte($startTime)) {
                return '終了時刻は、開始時刻より後にしてください。';
            }

            $previousStart = $entry->started_at;
            $entry->started_at = $startTime;
            $error = $this->applyEndAndLinkNext($entry, $endedAt);
            if ($error !== null) {
                $entry->started_at = $previousStart;

                return $error;
            }
        }

        $entry->started_at = $startTime;
        $entry->memo = trim($work['memo']);
        $this->assignWork($entry, $work);

        if ($entry->ended_at !== null && $this->overlaps($workDate, CarbonImmutable::parse($entry->started_at), CarbonImmutable::parse($entry->ended_at), $entry->id)) {
            return 'その時刻には、すでに区間があります。';
        }

        $entry->save();

        return null;
    }

    /**
     * @param  array{is_break: bool, task_id: ?string, project_id: ?string, activity_id: ?string, memo: string}  $work
     */
    private function updateAcrossMidnight(
        TimeEntry $entry,
        CarbonImmutable $workDate,
        CarbonImmutable $startTime,
        CarbonImmutable $endedAt,
        array $work,
    ): ?string {
        if ($startTime->gte($workDate->setTime(23, 59))) {
            return '開始時刻は、23:59 より前にしてください。';
        }

        if ($endedAt->lte($workDate->addDay()->startOfDay())) {
            return '翌日の終了時刻は、0:00 より後にしてください。';
        }

        $next = $this->nextEntry($entry);
        if ($next !== null && $endedAt->gt($next->started_at)) {
            if ($next->ended_at !== null && CarbonImmutable::parse($next->ended_at)->toDateString() === $workDate->toDateString()) {
                return 'この区間の後ろに、同じ日の区間があります。';
            }

            $linkError = $this->moveNextStart($next, $endedAt, $startTime, $next->ended_at === null);
            if ($linkError !== null) {
                return $linkError;
            }

            $next->save();
        }

        if ($this->hasSameDaySuccessor($entry, $startTime, $next?->id) || $this->overlaps($workDate, $startTime, $endedAt, $entry->id)) {
            return 'この区間の後ろに、同じ日の区間があります。';
        }

        $entry->started_at = $startTime;
        $entry->ended_at = $endedAt;
        $entry->memo = trim($work['memo']);
        $this->assignWork($entry, $work);
        $entry->save();

        return null;
    }

    private function overnightAddError(CarbonImmutable $workDate, CarbonImmutable $startedAt, CarbonImmutable $endedAt): ?string
    {
        if ($endedAt->toDateString() > $workDate->toDateString()) {
            if ($startedAt->gte($workDate->setTime(23, 59))) {
                return '開始時刻は、23:59 より前にしてください。';
            }

            if ($endedAt->lte($workDate->addDay()->startOfDay())) {
                return '翌日の終了時刻は、0:00 より後にしてください。';
            }

            return null;
        }

        if ($endedAt->lte($startedAt)) {
            return '終了時刻は、開始時刻より後にしてください。';
        }

        return null;
    }

    private function moveFollowingStart(
        CarbonImmutable $workDate,
        CarbonImmutable $gapStart,
        CarbonImmutable $gapEnd,
        CarbonImmutable $endedAt,
    ): ?string {
        if ($endedAt->equalTo($gapEnd)) {
            return null;
        }

        $next = $this->entryStartingAt($workDate, $gapEnd);
        if ($next === null) {
            return '終了時刻を変更できません。';
        }

        $error = $this->moveNextStart($next, $endedAt, $gapStart);
        if ($error !== null) {
            return $error;
        }

        $next->save();

        return null;
    }

    private function applyEndAndLinkNext(TimeEntry $entry, CarbonImmutable $endedAt): ?string
    {
        if ($entry->ended_at !== null && CarbonImmutable::parse($entry->ended_at)->equalTo($endedAt)) {
            $entry->ended_at = $endedAt;

            return null;
        }

        $next = $this->nextEntry($entry);
        if ($next !== null && $this->startsNextDay($next, CarbonImmutable::parse($entry->work_date)->startOfDay()) === ($endedAt->toDateString() > $entry->work_date->toDateString())) {
            $error = $this->moveNextStart($next, $endedAt, CarbonImmutable::parse($entry->started_at));
            if ($error !== null) {
                return $error;
            }

            $next->save();
        }

        $entry->ended_at = $endedAt;

        return null;
    }

    private function moveNextStart(
        TimeEntry $next,
        CarbonImmutable $newStart,
        CarbonImmutable $previousStart,
        bool $allowBeyondNow = false,
    ): ?string {
        if ($newStart->lte($previousStart)) {
            return '終了時刻は、開始時刻より後にしてください。';
        }

        if ($next->ended_at !== null) {
            if ($newStart->gte($next->ended_at)) {
                return '次の区間の終了より前にしてください。';
            }
        } elseif (! $allowBeyondNow) {
            $effectiveEnd = $this->calculator->effectiveEnd($next, $this->clock->nowMinute());
            if ($effectiveEnd !== null && $newStart->gte($effectiveEnd)) {
                return '次の区間の終了より前にしてください。';
            }
        }

        $next->started_at = $newStart;

        return null;
    }

    private function overlaps(
        CarbonImmutable $workDate,
        CarbonImmutable $startedAt,
        CarbonImmutable $endedAt,
        int|string|null $ignoreId = null,
    ): bool {
        $now = $this->clock->nowMinute();

        foreach ($this->dayEntries($workDate) as $entry) {
            if ($ignoreId !== null && (string) $entry->id === (string) $ignoreId) {
                continue;
            }

            $entryStart = CarbonImmutable::parse($entry->started_at);
            $entryEnd = $this->calculator->effectiveEnd($entry, $now);
            if ($entryEnd === null || $entryEnd->lte($entryStart)) {
                continue;
            }

            if ($startedAt->lt($entryEnd) && $entryStart->lt($endedAt)) {
                return true;
            }
        }

        return false;
    }

    private function nextEntry(TimeEntry $current): ?TimeEntry
    {
        $occupiedEnd = $this->calculator->effectiveEnd($current, $this->clock->nowMinute());
        $currentStart = CarbonImmutable::parse($current->started_at);

        return $this->dayEntries(CarbonImmutable::parse($current->work_date)->startOfDay())
            ->first(function (TimeEntry $entry) use ($current, $occupiedEnd, $currentStart): bool {
                if ($entry->id === $current->id) {
                    return false;
                }

                $start = CarbonImmutable::parse($entry->started_at);

                return $occupiedEnd !== null ? $start->gte($occupiedEnd) : $start->gt($currentStart);
            });
    }

    private function entryStartingAt(CarbonImmutable $workDate, CarbonImmutable $startedAt): ?TimeEntry
    {
        return $this->dayEntries($workDate)
            ->first(fn (TimeEntry $entry): bool => CarbonImmutable::parse($entry->started_at)->equalTo($startedAt));
    }

    private function hasSameDaySuccessor(TimeEntry $entry, CarbonImmutable $startTime, int|string|null $ignoreId): bool
    {
        $workDate = $entry->work_date->toDateString();

        return $this->dayEntries(CarbonImmutable::parse($entry->work_date)->startOfDay())
            ->contains(function (TimeEntry $other) use ($entry, $startTime, $ignoreId, $workDate): bool {
                return $other->id !== $entry->id
                    && (string) $other->id !== (string) $ignoreId
                    && CarbonImmutable::parse($other->started_at)->toDateString() === $workDate
                    && CarbonImmutable::parse($other->started_at)->gte($startTime);
            });
    }

    /**
     * @return Collection<int, TimeEntry>
     */
    private function dayEntries(CarbonImmutable $workDate): Collection
    {
        return TimeEntry::query()
            ->whereDate('work_date', $workDate->toDateString())
            ->orderBy('started_at')
            ->orderBy('id')
            ->get();
    }

    private function startsNextDay(TimeEntry $entry, CarbonImmutable $workDate): bool
    {
        return CarbonImmutable::parse($entry->started_at)->toDateString() > $workDate->toDateString();
    }

    /**
     * @param  array{is_break: bool, task_id: ?string, project_id: ?string, activity_id: ?string, memo: string}  $work
     */
    private function validateWork(array $work): ?string
    {
        if ($work['is_break']) {
            return null;
        }

        if ($work['activity_id'] !== null) {
            $activity = Activity::query()->find($work['activity_id']);
            $project = $work['project_id'] === null ? null : Project::query()->find($work['project_id']);

            if ($activity === null || $project === null) {
                return '内容を選んでください。';
            }

            return null;
        }

        if ($work['task_id'] === null || Task::query()->find($work['task_id']) === null) {
            return '内容を選んでください。';
        }

        return null;
    }

    /**
     * @param  array{is_break: bool, task_id: ?string, project_id: ?string, activity_id: ?string, memo: string}  $work
     */
    private function assignWork(TimeEntry $entry, array $work): void
    {
        $entry->is_break = $work['is_break'];

        if ($work['is_break']) {
            $entry->task_id = null;
            $entry->project_id = null;
            $entry->activity_id = null;
            $entry->activity_name = '';

            return;
        }

        if ($work['activity_id'] !== null) {
            $activity = Activity::query()->findOrFail($work['activity_id']);
            $entry->task_id = null;
            $entry->project_id = $work['project_id'];
            $entry->activity_id = $activity->id;
            $entry->activity_name = $activity->name;

            return;
        }

        $task = Task::query()->findOrFail($work['task_id']);
        $taskChanged = $entry->task_id !== $task->id;
        $entry->task_id = $task->id;
        $entry->activity_id = null;
        $entry->activity_name = '';

        if ($taskChanged || $entry->project_id === null) {
            $entry->project_id = $task->project_id;
        }

        if ($task->status === TaskStatus::NotStarted) {
            $task->status = TaskStatus::InProgress;
            $task->save();
        }
    }

    private function lockDay(CarbonImmutable $workDate): void
    {
        TimeEntry::query()
            ->whereDate('work_date', $workDate->toDateString())
            ->lockForUpdate()
            ->get();
    }

    /**
     * @param  callable(): ?string  $callback
     */
    private function commitOrRollback(callable $callback): ?string
    {
        DB::beginTransaction();

        try {
            $error = $callback();

            if ($error !== null) {
                DB::rollBack();

                return $error;
            }

            DB::commit();

            return null;
        } catch (\Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }
}
