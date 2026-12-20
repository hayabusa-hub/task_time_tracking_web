<?php

namespace App\Tracking;

use App\Models\Project;
use App\Models\ProjectRound;
use Carbon\CarbonImmutable;

class ProjectRoundBook
{
    public function __construct(private TimeFormatter $formatter) {}

    public function save(CarbonImmutable $date, Project $project, string $text, int $actualMinutes): ?string
    {
        $parsed = $this->formatter->parseRound($text);

        if ($parsed['error'] !== null) {
            return $parsed['error'];
        }

        $existing = ProjectRound::query()
            ->whereDate('work_date', $date->toDateString())
            ->where('project_id', $project->id)
            ->first();

        if ($parsed['minutes'] === null) {
            $existing?->delete();

            return null;
        }

        if ($existing === null && $parsed['minutes'] === $actualMinutes) {
            return null;
        }

        if ($existing !== null && $existing->rounded_minutes === $parsed['minutes']) {
            return null;
        }

        if ($existing === null) {
            ProjectRound::query()->create([
                'work_date' => $date->toDateString(),
                'project_id' => $project->id,
                'rounded_minutes' => $parsed['minutes'],
            ]);

            return null;
        }

        $existing->rounded_minutes = $parsed['minutes'];
        $existing->save();

        return null;
    }
}
