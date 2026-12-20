<?php

namespace App\Livewire;

use App\Models\Project;
use App\Tracking\MasterCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('案件管理')]
class ManageProjects extends Component
{
    public string $name = '';

    public bool $unused = false;

    public bool $showUnused = false;

    public string $editingId = '';

    public string $editName = '';

    public bool $editUnused = false;

    public string $actionError = '';

    private MasterCatalog $catalog;

    public function boot(MasterCatalog $catalog): void
    {
        $this->catalog = $catalog;
    }

    public function save(): void
    {
        $this->name = trim($this->name);
        $this->actionError = '';

        $this->validate([
            'name' => ['required', 'string', 'max:255', 'unique:projects,name'],
        ], [
            'name.required' => '案件名を入力してください。',
            'name.unique' => '同じ案件名がすでにあります。',
        ]);

        $this->catalog->createProject($this->name, $this->unused);
        $this->reset(['name', 'unused']);
    }

    public function startEdit(string $projectId): void
    {
        $project = Project::query()->findOrFail($projectId);

        $this->editingId = $project->id;
        $this->editName = $project->name;
        $this->editUnused = $project->unused;
        $this->actionError = '';
        $this->resetValidation();
    }

    public function cancelEdit(): void
    {
        $this->reset(['editingId', 'editName', 'editUnused']);
        $this->resetValidation();
    }

    public function update(): void
    {
        $this->editName = trim($this->editName);
        $this->actionError = '';

        $this->validate([
            'editName' => ['required', 'string', 'max:255', Rule::unique('projects', 'name')->ignore($this->editingId)],
        ], [
            'editName.required' => '案件名を入力してください。',
            'editName.unique' => '同じ案件名がすでにあります。',
        ]);

        $project = Project::query()->findOrFail($this->editingId);
        $this->catalog->updateProject($project, $this->editName, $this->editUnused);
        $this->cancelEdit();
    }

    public function toggleUnused(string $projectId): void
    {
        $project = Project::query()->findOrFail($projectId);
        $this->catalog->updateProject($project, $project->name, ! $project->unused);
    }

    public function delete(string $projectId): void
    {
        $project = Project::query()->findOrFail($projectId);
        $error = $this->catalog->deleteProject($project);

        if ($error !== null) {
            $this->actionError = $error;

            return;
        }

        if ($this->editingId === $projectId) {
            $this->cancelEdit();
        }

        $this->actionError = '';
    }

    public function moveUp(string $projectId): void
    {
        $this->move($projectId, -1);
    }

    public function moveDown(string $projectId): void
    {
        $this->move($projectId, 1);
    }

    public function render(): View
    {
        return view('livewire.manage-projects', [
            'projects' => Project::query()
                ->withCount('tasks')
                ->when(! $this->showUnused, fn ($query) => $query->where('unused', false))
                ->orderBy('display_order')
                ->orderBy('id')
                ->get(),
        ]);
    }

    private function move(string $projectId, int $direction): void
    {
        $project = Project::query()->findOrFail($projectId);
        $this->catalog->moveProject($project, $direction, $this->showUnused);
        $this->actionError = '';
    }
}
