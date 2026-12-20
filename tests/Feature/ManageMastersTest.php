<?php

namespace Tests\Feature;

use App\Livewire\ManageActivities;
use App\Livewire\ManageProjects;
use App\Livewire\ManageTasks;
use App\Models\Project;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ManageMastersTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_project_can_be_created_from_the_management_page(): void
    {
        Livewire::test(ManageProjects::class)
            ->set('name', '新規案件')
            ->call('save')
            ->assertSee('新規案件');

        $this->assertDatabaseHas('projects', [
            'name' => '新規案件',
            'unused' => false,
        ]);
    }

    public function test_task_can_be_created_for_a_project(): void
    {
        $project = Project::factory()->create(['name' => '案件A']);

        Livewire::test(ManageTasks::class)
            ->set('projectId', $project->id)
            ->set('name', '実装')
            ->call('save')
            ->assertSee('実装');

        $this->assertDatabaseHas('tasks', [
            'project_id' => $project->id,
            'name' => '実装',
            'status' => '進行中',
        ]);
    }

    public function test_activity_name_must_be_unique(): void
    {
        Livewire::test(ManageActivities::class)
            ->set('name', '会議')
            ->call('save')
            ->assertSee('会議');

        Livewire::test(ManageActivities::class)
            ->set('name', '会議')
            ->call('save')
            ->assertHasErrors(['name']);
    }
}
