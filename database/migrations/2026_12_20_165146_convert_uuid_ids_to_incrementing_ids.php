<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if ($this->idsAreIntegers()) {
            return;
        }

        Schema::disableForeignKeyConstraints();

        $this->dropUuidForeignKeys();

        $projectMap = $this->mapIds('projects');
        $activityMap = $this->mapIds('activities');
        $taskMap = $this->mapIds('tasks');
        $entryMap = $this->mapIds('time_entries');

        $this->replaceMappedColumn('tasks', 'project_id', $projectMap, false);
        $this->replaceMappedColumn('time_entries', 'task_id', $taskMap, true);
        $this->replaceMappedColumn('time_entries', 'project_id', $projectMap, true);
        $this->replaceMappedColumn('time_entries', 'activity_id', $activityMap, true);
        $this->replaceMappedColumn('project_rounds', 'project_id', $projectMap, false, true);

        $this->replacePrimaryIds('projects', $projectMap);
        $this->replacePrimaryIds('activities', $activityMap);
        $this->replacePrimaryIds('tasks', $taskMap);
        $this->replacePrimaryIds('time_entries', $entryMap);

        Schema::table('tasks', function (Blueprint $table) {
            $table->foreign('project_id')->references('id')->on('projects')->restrictOnDelete();
            $table->index(['project_id', 'display_order']);
        });

        Schema::table('time_entries', function (Blueprint $table) {
            $table->foreign('task_id')->references('id')->on('tasks')->restrictOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->restrictOnDelete();
            $table->foreign('activity_id')->references('id')->on('activities')->restrictOnDelete();
        });

        Schema::table('project_rounds', function (Blueprint $table) {
            $table->foreign('project_id')->references('id')->on('projects')->cascadeOnDelete();
        });

        Schema::enableForeignKeyConstraints();
    }

    public function down(): void
    {
        if (! $this->idsAreIntegers()) {
            return;
        }

        Schema::disableForeignKeyConstraints();

        Schema::table('tasks', function (Blueprint $table) {
            $table->dropForeign(['project_id']);
            $table->dropIndex(['project_id', 'display_order']);
        });

        Schema::table('time_entries', function (Blueprint $table) {
            $table->dropForeign(['task_id']);
            $table->dropForeign(['project_id']);
            $table->dropForeign(['activity_id']);
        });

        Schema::table('project_rounds', function (Blueprint $table) {
            $table->dropForeign(['project_id']);
        });

        $projectMap = $this->mapIdsToUuid('projects');
        $activityMap = $this->mapIdsToUuid('activities');
        $taskMap = $this->mapIdsToUuid('tasks');
        $entryMap = $this->mapIdsToUuid('time_entries');

        $this->replaceMappedColumnWithUuid('tasks', 'project_id', $projectMap, false);
        $this->replaceMappedColumnWithUuid('time_entries', 'task_id', $taskMap, true);
        $this->replaceMappedColumnWithUuid('time_entries', 'project_id', $projectMap, true);
        $this->replaceMappedColumnWithUuid('time_entries', 'activity_id', $activityMap, true);
        $this->replaceMappedColumnWithUuid('project_rounds', 'project_id', $projectMap, false, true);

        $this->replacePrimaryIdsWithUuid('projects', $projectMap);
        $this->replacePrimaryIdsWithUuid('activities', $activityMap);
        $this->replacePrimaryIdsWithUuid('tasks', $taskMap);
        $this->replacePrimaryIdsWithUuid('time_entries', $entryMap);

        Schema::table('tasks', function (Blueprint $table) {
            $table->foreign('project_id')->references('id')->on('projects')->restrictOnDelete();
            $table->index(['project_id', 'display_order']);
        });

        Schema::table('time_entries', function (Blueprint $table) {
            $table->foreign('task_id')->references('id')->on('tasks')->restrictOnDelete();
            $table->foreign('project_id')->references('id')->on('projects')->restrictOnDelete();
            $table->foreign('activity_id')->references('id')->on('activities')->restrictOnDelete();
        });

        Schema::table('project_rounds', function (Blueprint $table) {
            $table->foreign('project_id')->references('id')->on('projects')->cascadeOnDelete();
        });

        Schema::enableForeignKeyConstraints();
    }

    private function idsAreIntegers(): bool
    {
        return in_array(Schema::getColumnType('projects', 'id'), ['integer', 'bigint'], true);
    }

    private function dropUuidForeignKeys(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropForeign(['project_id']);
            $table->dropIndex(['project_id', 'display_order']);
        });

        Schema::table('time_entries', function (Blueprint $table) {
            $table->dropForeign(['task_id']);
            $table->dropForeign(['project_id']);
            $table->dropForeign(['activity_id']);
        });

        Schema::table('project_rounds', function (Blueprint $table) {
            $table->dropForeign(['project_id']);
        });
    }

    /**
     * @return array<string, int>
     */
    private function mapIds(string $table): array
    {
        Schema::table($table, function (Blueprint $blueprint) {
            $blueprint->unsignedBigInteger('new_id')->nullable();
        });

        $map = [];
        $nextId = 1;

        foreach (DB::table($table)->orderBy('created_at')->orderBy('id')->get(['id']) as $row) {
            $map[(string) $row->id] = $nextId;
            DB::table($table)->where('id', $row->id)->update(['new_id' => $nextId]);
            $nextId++;
        }

        return $map;
    }

    /**
     * @param  array<string, int>  $map
     */
    private function replaceMappedColumn(string $table, string $column, array $map, bool $nullable, bool $compositePrimary = false): void
    {
        $temporary = 'new_'.$column;

        Schema::table($table, function (Blueprint $blueprint) use ($temporary, $nullable) {
            $definition = $blueprint->unsignedBigInteger($temporary);

            if ($nullable) {
                $definition->nullable();
            }
        });

        foreach (DB::table($table)->get() as $row) {
            $current = $row->{$column};
            $query = DB::table($table);

            if ($compositePrimary) {
                $query->where('work_date', $row->work_date)->where($column, $current);
            } else {
                $query->where('id', $row->id);
            }

            $query->update([
                $temporary => $current === null ? null : $map[(string) $current],
            ]);
        }

        if ($compositePrimary) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropPrimary();
            });
        }

        Schema::table($table, function (Blueprint $blueprint) use ($column) {
            $blueprint->dropColumn($column);
        });

        Schema::table($table, function (Blueprint $blueprint) use ($temporary, $column) {
            $blueprint->renameColumn($temporary, $column);
        });

        if ($compositePrimary) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->primary(['work_date', 'project_id']);
            });
        }
    }

    /**
     * @param  array<string, int>  $map
     */
    private function replacePrimaryIds(string $table, array $map): void
    {
        Schema::table($table, function (Blueprint $blueprint) {
            $blueprint->dropPrimary();
            $blueprint->dropColumn('id');
        });

        Schema::table($table, function (Blueprint $blueprint) {
            $blueprint->renameColumn('new_id', 'id');
        });

        $nextId = (count($map) > 0 ? max($map) : 0) + 1;

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE {$table} MODIFY id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY");
            DB::statement("ALTER TABLE {$table} AUTO_INCREMENT = {$nextId}");

            return;
        }

        Schema::table($table, function (Blueprint $blueprint) {
            $blueprint->primary('id');
        });
    }

    /**
     * @return array<int, string>
     */
    private function mapIdsToUuid(string $table): array
    {
        Schema::table($table, function (Blueprint $blueprint) {
            $blueprint->uuid('new_id')->nullable();
        });

        $map = [];

        foreach (DB::table($table)->orderBy('id')->get(['id']) as $row) {
            $uuid = (string) Str::uuid();
            $map[(int) $row->id] = $uuid;
            DB::table($table)->where('id', $row->id)->update(['new_id' => $uuid]);
        }

        return $map;
    }

    /**
     * @param  array<int, string>  $map
     */
    private function replaceMappedColumnWithUuid(string $table, string $column, array $map, bool $nullable, bool $compositePrimary = false): void
    {
        $temporary = 'new_'.$column;

        Schema::table($table, function (Blueprint $blueprint) use ($temporary, $nullable) {
            $definition = $blueprint->uuid($temporary);

            if ($nullable) {
                $definition->nullable();
            }
        });

        foreach (DB::table($table)->get() as $row) {
            $current = $row->{$column};
            $query = DB::table($table);

            if ($compositePrimary) {
                $query->where('work_date', $row->work_date)->where($column, $current);
            } else {
                $query->where('id', $row->id);
            }

            $query->update([
                $temporary => $current === null ? null : $map[(int) $current],
            ]);
        }

        if ($compositePrimary) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropPrimary();
            });
        }

        Schema::table($table, function (Blueprint $blueprint) use ($column) {
            $blueprint->dropColumn($column);
        });

        Schema::table($table, function (Blueprint $blueprint) use ($temporary, $column) {
            $blueprint->renameColumn($temporary, $column);
        });

        if ($compositePrimary) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->primary(['work_date', 'project_id']);
            });
        }
    }

    /**
     * @param  array<int, string>  $map
     */
    private function replacePrimaryIdsWithUuid(string $table, array $map): void
    {
        Schema::table($table, function (Blueprint $blueprint) {
            $blueprint->dropPrimary();
            $blueprint->dropColumn('id');
        });

        Schema::table($table, function (Blueprint $blueprint) {
            $blueprint->renameColumn('new_id', 'id');
            $blueprint->primary('id');
        });
    }
};
