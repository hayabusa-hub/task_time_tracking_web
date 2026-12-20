<?php

namespace App\Livewire;

use App\Models\Project;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('案件管理')]
class ManageProjects extends Component
{
    public string $name = '';

    public bool $unused = false;

    public function save(): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:255'],
        ], [
            'name.required' => '案件名を入力してください。',
        ]);

        $nextOrder = (int) Project::query()->max('display_order') + 1;

        Project::query()->create([
            'name' => trim($this->name),
            'display_order' => $nextOrder,
            'unused' => $this->unused,
        ]);

        $this->reset(['name', 'unused']);
    }

    public function toggleUnused(string $projectId): void
    {
        $project = Project::query()->findOrFail($projectId);
        $project->unused = ! $project->unused;
        $project->save();
    }

    public function render(): View
    {
        return view('livewire.manage-projects', [
            'projects' => Project::query()->orderBy('display_order')->orderBy('id')->get(),
        ]);
    }
}
