<?php

namespace App\Livewire;

use App\Models\Activity;
use App\Tracking\MasterCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('共通項目')]
class ManageActivities extends Component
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
            'name' => ['required', 'string', 'max:255', 'unique:activities,name'],
        ], [
            'name.required' => '項目名を入力してください。',
            'name.unique' => '同じ項目名がすでにあります。',
        ]);

        $this->catalog->createActivity($this->name, $this->unused);
        $this->reset(['name', 'unused']);
    }

    public function startEdit(string $activityId): void
    {
        $activity = Activity::query()->findOrFail($activityId);

        $this->editingId = $activity->id;
        $this->editName = $activity->name;
        $this->editUnused = $activity->unused;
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
            'editName' => ['required', 'string', 'max:255', Rule::unique('activities', 'name')->ignore($this->editingId)],
        ], [
            'editName.required' => '項目名を入力してください。',
            'editName.unique' => '同じ項目名がすでにあります。',
        ]);

        $activity = Activity::query()->findOrFail($this->editingId);
        $this->catalog->updateActivity($activity, $this->editName, $this->editUnused);
        $this->cancelEdit();
    }

    public function toggleUnused(string $activityId): void
    {
        $activity = Activity::query()->findOrFail($activityId);
        $this->catalog->updateActivity($activity, $activity->name, ! $activity->unused);
    }

    public function delete(string $activityId): void
    {
        $activity = Activity::query()->findOrFail($activityId);
        $error = $this->catalog->deleteActivity($activity);

        if ($error !== null) {
            $this->actionError = $error;

            return;
        }

        if ($this->editingId === $activityId) {
            $this->cancelEdit();
        }

        $this->actionError = '';
    }

    public function moveUp(string $activityId): void
    {
        $this->move($activityId, -1);
    }

    public function moveDown(string $activityId): void
    {
        $this->move($activityId, 1);
    }

    public function render(): View
    {
        return view('livewire.manage-activities', [
            'activities' => Activity::query()
                ->when(! $this->showUnused, fn ($query) => $query->where('unused', false))
                ->orderBy('display_order')
                ->orderBy('id')
                ->get(),
        ]);
    }

    private function move(string $activityId, int $direction): void
    {
        $activity = Activity::query()->findOrFail($activityId);
        $this->catalog->moveActivity($activity, $direction, $this->showUnused);
        $this->actionError = '';
    }
}
