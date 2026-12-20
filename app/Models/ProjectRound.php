<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectRound extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'work_date',
        'project_id',
        'rounded_minutes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'rounded_minutes' => 'integer',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @param  Builder<ProjectRound>  $query
     * @return Builder<ProjectRound>
     */
    protected function setKeysForSaveQuery($query)
    {
        return $query
            ->where('work_date', $this->getOriginal('work_date') ?? $this->work_date)
            ->where('project_id', $this->getOriginal('project_id') ?? $this->project_id);
    }
}
