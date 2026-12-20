<?php

use App\Livewire\DailyTracker;
use App\Livewire\ManageActivities;
use App\Livewire\ManageProjects;
use App\Livewire\ManageTasks;
use Illuminate\Support\Facades\Route;

Route::livewire('/', DailyTracker::class)->name('daily');
Route::livewire('/projects', ManageProjects::class)->name('projects');
Route::livewire('/tasks', ManageTasks::class)->name('tasks');
Route::livewire('/activities', ManageActivities::class)->name('activities');
