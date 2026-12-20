<div
    class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]"
    @if ($this->board['is_running']) wire:poll.15s="refreshClock" @endif
>
    <section class="flex flex-col gap-4">
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" wire:click="previousDay" class="rounded-md border border-stone-300 bg-white px-3 py-1.5 text-sm">‹</button>
            <p class="min-w-40 text-center text-lg font-medium">{{ $this->board['date_text'] }}</p>
            <button type="button" wire:click="nextDay" class="rounded-md border border-stone-300 bg-white px-3 py-1.5 text-sm">›</button>
            <button
                type="button"
                wire:click="goToday"
                @disabled($this->board['is_today'])
                class="rounded-md border border-stone-300 bg-white px-3 py-1.5 text-sm disabled:border-stone-200 disabled:bg-stone-50 disabled:text-stone-400"
            >今日</button>
            <a href="{{ route('month') }}" class="rounded-md border border-stone-300 bg-white px-3 py-1.5 text-sm">月次</a>
        </div>

        <div @class([
            'rounded-lg border p-4',
            'border-sky-300 bg-sky-50' => $this->board['is_running'] && ! $this->board['is_break_running'],
            'border-amber-300 bg-amber-50' => $this->board['is_break_running'],
            'border-stone-200 bg-white' => ! $this->board['is_running'],
        ])>
            @if ($this->board['is_running'])
                <p class="font-medium">
                    計測中
                    <span class="ml-3">{{ $this->board['running_name'] }}</span>
                    <span class="ml-3 text-sm text-stone-600">{{ $this->board['running_start'] }}</span>
                    @if ($this->board['running_continued'] !== '')
                        <span class="ml-3 text-sm text-stone-600">{{ $this->board['running_continued'] }}</span>
                    @endif
                </p>
            @else
                <p class="text-sm text-stone-500">計測中の区間はありません</p>
            @endif

            <div class="mt-3 flex flex-wrap gap-2">
                <button type="button" wire:click="openStartPanel" class="rounded-md bg-stone-900 px-3 py-1.5 text-sm text-white">
                    {{ $this->board['start_label'] }}
                </button>
                @unless ($this->board['is_break_running'])
                    <button type="button" wire:click="startBreak" class="rounded-md border border-amber-400 bg-white px-3 py-1.5 text-sm text-amber-800">
                        休憩を開始
                    </button>
                @endunless
                @if ($this->board['can_end_work'])
                    <button
                        type="button"
                        wire:click="endWork"
                        wire:confirm="この日の業務を終了します。計測中の区間は、今の時刻で閉じます。よろしいですか。"
                        class="rounded-md border border-stone-300 bg-white px-3 py-1.5 text-sm"
                    >
                        業務を終了
                    </button>
                @endif
            </div>
        </div>

        @if ($showStartPanel)
            <div class="rounded-lg border border-stone-200 bg-white p-4">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-lg font-medium">次のタスク</h2>
                    <button type="button" wire:click="closeStartPanel" class="text-sm text-stone-500">閉じる</button>
                </div>

                <label class="mt-4 block text-sm text-stone-600">案件</label>
                <select wire:model.live="selectedProjectId" class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2">
                    <option value="">選択してください</option>
                    @foreach ($this->choosableProjects as $project)
                        <option value="{{ $project->id }}">{{ $project->name }}</option>
                    @endforeach
                </select>

                <p class="mt-4 text-sm text-stone-600">タスク</p>
                <div class="mt-1 max-h-56 overflow-auto rounded-md border border-stone-200">
                    @forelse ($this->choosableTasks as $task)
                        <button
                            type="button"
                            wire:click="$set('selectedTaskId', '{{ $task->id }}')"
                            @class([
                                'block w-full px-3 py-2 text-left text-sm',
                                'bg-sky-100' => (string) $selectedTaskId === (string) $task->id,
                                'hover:bg-stone-50' => (string) $selectedTaskId !== (string) $task->id,
                            ])
                        >
                            {{ $task->name }}
                        </button>
                    @empty
                        <p class="px-3 py-4 text-sm text-stone-500">この案件の未着手・進行中のタスクはありません。</p>
                    @endforelse
                </div>
                @error('selectedTaskId')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                @enderror

                <div class="mt-3 flex flex-wrap gap-2">
                    <input type="text" wire:model="newTaskName" placeholder="新しいタスク名" class="min-w-48 flex-1 rounded-md border border-stone-300 px-3 py-2 text-sm">
                    <button type="button" wire:click="addTaskAndSelect" class="rounded-md border border-stone-300 px-3 py-2 text-sm">新しいタスク</button>
                </div>
                @error('newTaskName')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                @enderror

                <p class="mt-4 text-sm text-stone-600">共通項目</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    @forelse ($this->choosableActivities as $activity)
                        <button type="button" wire:click="startActivity('{{ $activity->id }}')" class="rounded-md border border-stone-300 px-3 py-1.5 text-sm">
                            {{ $activity->name }}
                        </button>
                    @empty
                        <p class="text-sm text-stone-500">共通項目はありません。</p>
                    @endforelse
                </div>
                @error('selectedProjectId')
                    <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
                @enderror

                <label class="mt-4 block text-sm text-stone-600">メモ</label>
                <input type="text" wire:model="memo" maxlength="200" class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2">

                <div class="mt-4">
                    <button type="button" wire:click="startSelected" class="rounded-md bg-stone-900 px-4 py-2 text-sm text-white">タスクを開始</button>
                </div>
            </div>
        @endif

        @if ($showIntervalPanel)
            <form wire:submit="saveInterval" class="rounded-lg border border-stone-200 bg-white p-4">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-lg font-medium">
                        {{ $intervalMode === 'add' ? '区間を追加' : '区間を編集' }}
                    </h2>
                    <button type="button" wire:click="closeIntervalPanel" class="text-sm text-stone-500">閉じる</button>
                </div>

                @if ($intervalError !== '')
                    <p class="mt-3 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $intervalError }}</p>
                @endif

                <label class="mt-4 block text-sm text-stone-600">開始</label>
                @if ($canEditStart)
                    <div class="mt-1 flex flex-wrap items-center gap-3">
                        <input type="time" wire:model="startTime" class="rounded-md border border-stone-300 px-3 py-2">
                        @if ($startNextDay)
                            <span class="text-sm text-stone-600">翌日</span>
                        @endif
                    </div>
                @else
                    <p class="mt-1 font-medium">
                        {{ $startNextDay ? '翌 ' : '' }}{{ $startTime }}
                    </p>
                @endif

                <label class="mt-4 block text-sm text-stone-600">終了</label>
                @if ($canKeepRunning)
                    <label class="mt-1 flex items-center gap-2 text-sm">
                        <input type="checkbox" wire:model.live="keepRunning">
                        計測を続ける
                    </label>
                @endif
                @unless ($keepRunning)
                    <div class="mt-1 flex flex-wrap items-center gap-3">
                        <input type="time" wire:model="endTime" class="rounded-md border border-stone-300 px-3 py-2">
                        <label class="flex items-center gap-2 text-sm">
                            <input type="checkbox" wire:model="endNextDay">
                            翌日
                        </label>
                    </div>
                @endunless

                <p class="mt-4 text-sm text-stone-600">内容</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    @if ($intervalMode !== 'add')
                        <button
                            type="button"
                            wire:click="$set('contentKind', 'gap')"
                            @class([
                                'rounded-md border px-3 py-1.5 text-sm',
                                'border-stone-900 bg-stone-900 text-white' => $contentKind === 'gap',
                                'border-stone-300 bg-white' => $contentKind !== 'gap',
                            ])
                        >
                            未記入
                        </button>
                    @endif
                    <button
                        type="button"
                        wire:click="$set('contentKind', 'break')"
                        @class([
                            'rounded-md border px-3 py-1.5 text-sm',
                            'border-amber-700 bg-amber-700 text-white' => $contentKind === 'break',
                            'border-amber-400 bg-white text-amber-800' => $contentKind !== 'break',
                        ])
                    >
                        休憩
                    </button>
                    <button
                        type="button"
                        wire:click="$set('contentKind', 'task')"
                        @class([
                            'rounded-md border px-3 py-1.5 text-sm',
                            'border-stone-900 bg-stone-900 text-white' => $contentKind === 'task',
                            'border-stone-300 bg-white' => $contentKind !== 'task',
                        ])
                    >
                        タスク
                    </button>
                    <button
                        type="button"
                        wire:click="$set('contentKind', 'activity')"
                        @class([
                            'rounded-md border px-3 py-1.5 text-sm',
                            'border-stone-900 bg-stone-900 text-white' => $contentKind === 'activity',
                            'border-stone-300 bg-white' => $contentKind !== 'activity',
                        ])
                    >
                        共通項目
                    </button>
                </div>

                @if ($contentKind === 'task' || $contentKind === 'activity')
                    <label class="mt-4 block text-sm text-stone-600">案件</label>
                    <select wire:model.live="editProjectId" class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2">
                        <option value="">選択してください</option>
                        @foreach ($this->editProjects as $project)
                            <option value="{{ $project->id }}">{{ $project->name }}</option>
                        @endforeach
                    </select>
                @endif

                @if ($contentKind === 'task')
                    <label class="mt-3 block text-sm text-stone-600">タスク</label>
                    <select wire:model="editTaskId" class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2">
                        <option value="">選択してください</option>
                        @foreach ($this->editTasks as $task)
                            <option value="{{ $task->id }}">{{ $task->name }}</option>
                        @endforeach
                    </select>
                @endif

                @if ($contentKind === 'activity')
                    <label class="mt-3 block text-sm text-stone-600">共通項目</label>
                    <select wire:model="editActivityId" class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2">
                        <option value="">選択してください</option>
                        @foreach ($this->editActivities as $activity)
                            <option value="{{ $activity->id }}">{{ $activity->name }}</option>
                        @endforeach
                    </select>
                @endif

                @if ($contentKind === 'gap' && $intervalMode === 'edit')
                    <p class="mt-3 text-sm text-stone-500">保存すると、この区間の記録を外します。前後に区間があると、あいだは未記入になります。</p>
                @endif

                <label class="mt-4 block text-sm text-stone-600">メモ</label>
                <input type="text" wire:model="editMemo" maxlength="200" class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2">

                <div class="mt-4 flex flex-wrap gap-2">
                    <button type="submit" class="rounded-md bg-stone-900 px-4 py-2 text-sm text-white">
                        {{ $intervalMode === 'add' ? '追加' : '保存' }}
                    </button>
                    @if ($intervalMode === 'edit')
                        <button
                            type="button"
                            wire:click="deleteInterval"
                            wire:confirm="この区間を削除します。よろしいですか。"
                            class="rounded-md border border-red-300 bg-white px-4 py-2 text-sm text-red-700"
                        >
                            削除
                        </button>
                    @endif
                </div>
            </form>
        @endif

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap gap-6 text-sm">
                <p>稼働 <span class="font-medium">{{ $this->board['work_total'] }}</span></p>
                <p class="text-amber-800">休憩 <span class="font-medium">{{ $this->board['break_total'] }}</span></p>
                <p>未記入 <span class="font-medium">{{ $this->board['gap_total'] }}</span></p>
            </div>
            <button type="button" wire:click="openAddPanel" class="rounded-md border border-stone-300 bg-white px-3 py-1.5 text-sm">
                区間を追加
            </button>
        </div>

        <div class="overflow-hidden rounded-lg border border-stone-200 bg-white">
            <table class="w-full text-left text-sm">
                <thead class="bg-stone-50 text-stone-500">
                    <tr>
                        <th class="px-3 py-2 font-normal">開始</th>
                        <th class="px-3 py-2 font-normal">終了</th>
                        <th class="px-3 py-2 font-normal">内容</th>
                        <th class="px-3 py-2 text-right font-normal">長さ</th>
                        <th class="px-3 py-2 font-normal">メモ</th>
                        <th class="px-3 py-2 font-normal"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->board['rows'] as $row)
                        <tr
                            wire:key="{{ $row['id'] }}"
                            @class([
                                'border-t border-stone-100',
                                'bg-amber-50' => $row['is_break'],
                                'bg-sky-50' => $row['is_open'] && ! $row['is_break'],
                                'bg-stone-50 text-stone-500' => $row['is_gap'],
                            ])
                        >
                            <td class="px-3 py-2">{{ $row['start'] }}</td>
                            <td class="px-3 py-2">{{ $row['end'] }}</td>
                            <td @class(['px-3 py-2', 'text-amber-800' => $row['is_break']])>{{ $row['content'] }}</td>
                            <td class="px-3 py-2 text-right">{{ $row['duration'] }}</td>
                            <td class="px-3 py-2">{{ $row['memo'] }}</td>
                            <td class="px-3 py-2 text-right">
                                <div class="flex justify-end gap-3">
                                    @if ($row['task_id'] !== '')
                                        <button type="button" wire:click="showTaskDetail('{{ $row['id'] }}')" class="text-sm text-stone-600">詳細</button>
                                    @endif
                                    @if ($row['is_gap'])
                                        <button type="button" wire:click="openGapEditor('{{ $row['gap_start'] }}', '{{ $row['gap_end'] }}')" class="text-sm text-sky-700">編集</button>
                                    @else
                                        <button type="button" wire:click="openEntryEditor('{{ $row['id'] }}')" class="text-sm text-sky-700">編集</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-3 py-8 text-center text-stone-500">この日の区間はありません。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($this->taskDetail)
            <div class="rounded-lg border border-stone-200 bg-white p-4">
                <h2 class="text-lg font-medium">{{ $this->taskDetail['project'] === '' ? $this->taskDetail['name'] : $this->taskDetail['project'].'の'.$this->taskDetail['name'] }}</h2>
                <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">状態</dt><dd>{{ $this->taskDetail['status'] }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">予定</dt><dd>{{ $this->taskDetail['planned'] }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">累計</dt><dd>{{ $this->taskDetail['total'] }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">今月</dt><dd>{{ $this->taskDetail['month'] }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">残り</dt><dd @class(['text-red-700' => $this->taskDetail['remaining_over']])>{{ $this->taskDetail['remaining'] }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">着手開始日</dt><dd>{{ $this->taskDetail['first_worked'] }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">最終着手日</dt><dd>{{ $this->taskDetail['last_worked'] }}</dd></div>
                </dl>
            </div>
        @endif
    </section>

    <aside class="rounded-lg border border-stone-200 bg-white p-4">
        <h2 class="text-lg font-medium">この日の案件</h2>
        @if ($this->board['project_times'] === [])
            <p class="mt-4 text-sm text-stone-500">この日の案件別の実績はありません。</p>
        @else
            <div class="mt-4 grid grid-cols-[minmax(0,1fr)_4.5rem_5.5rem] gap-2 text-sm text-stone-500">
                <p>案件</p>
                <p>実績</p>
                <p>丸め</p>
            </div>
            <div class="mt-2 flex flex-col gap-2">
                @foreach ($this->board['project_times'] as $projectTime)
                    <div class="grid grid-cols-[minmax(0,1fr)_4.5rem_5.5rem] items-center gap-2 text-sm" wire:key="{{ $projectTime['id'] }}">
                        <p>{{ $projectTime['name'] }}</p>
                        <p class="font-medium">{{ $projectTime['actual'] }}</p>
                        <input
                            type="text"
                            wire:model="roundTexts.{{ $projectTime['id'] }}"
                            wire:blur="saveRound('{{ $projectTime['id'] }}')"
                            class="w-full rounded-md border border-stone-300 px-2 py-1"
                        >
                    </div>
                @endforeach
            </div>
            @if ($roundError !== '')
                <p class="mt-3 text-sm text-red-600">{{ $roundError }}</p>
            @endif
            <div class="mt-4 grid grid-cols-[minmax(0,1fr)_4.5rem_5.5rem] gap-2 border-t border-stone-100 pt-3 text-sm">
                <p class="font-medium">稼働</p>
                <p class="font-medium">{{ $this->board['actual_work_total'] }}</p>
                <p class="font-medium">{{ $this->board['round_work_total'] }}</p>
            </div>
            <div class="mt-2 grid grid-cols-[minmax(0,1fr)_4.5rem_5.5rem] gap-2 text-sm">
                <p class="font-medium">残業</p>
                <p class="font-medium">{{ $this->board['actual_overtime'] }}</p>
                <p class="font-medium">{{ $this->board['round_overtime'] }}</p>
            </div>
        @endif
    </aside>
</div>
