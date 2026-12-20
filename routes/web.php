<?php

use App\Livewire\DailyTracker;
use App\Livewire\ManageActivities;
use App\Livewire\ManageProjects;
use App\Livewire\ManageTasks;
use App\Livewire\MonthDays;
use App\Livewire\MonthOverview;
use App\Livewire\MonthProject;
use App\Livewire\TaskHistory;
use Illuminate\Support\Facades\Route;

Route::livewire('/', DailyTracker::class)->name('daily');
Route::livewire('/month', MonthOverview::class)->name('month');
Route::livewire('/month/days', MonthDays::class)->name('month.days');
Route::livewire('/month/projects/{project}', MonthProject::class)->name('month.project');
Route::livewire('/projects', ManageProjects::class)->name('projects');
Route::livewire('/tasks', ManageTasks::class)->name('tasks');
Route::livewire('/tasks/{task}/history', TaskHistory::class)->name('tasks.history');
Route::livewire('/activities', ManageActivities::class)->name('activities');
