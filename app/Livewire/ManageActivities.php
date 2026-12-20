<?php

namespace App\Livewire;

use App\Models\Activity;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('共通項目')]
class ManageActivities extends Component
{
    public string $name = '';

    public bool $unused = false;

    public function save(): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:255', 'unique:activities,name'],
        ], [
            'name.required' => '項目名を入力してください。',
            'name.unique' => '同じ項目名がすでにあります。',
        ]);

        $nextOrder = (int) Activity::query()->max('display_order') + 1;

        Activity::query()->create([
            'name' => trim($this->name),
            'display_order' => $nextOrder,
            'unused' => $this->unused,
        ]);

        $this->reset(['name', 'unused']);
    }

    public function toggleUnused(string $activityId): void
    {
        $activity = Activity::query()->findOrFail($activityId);
        $activity->unused = ! $activity->unused;
        $activity->save();
    }

    public function render(): View
    {
        return view('livewire.manage-activities', [
            'activities' => Activity::query()->orderBy('display_order')->orderBy('id')->get(),
        ]);
    }
}
