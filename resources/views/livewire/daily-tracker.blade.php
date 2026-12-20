<div
    class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]"
    @if ($this->board['is_running']) wire:poll.15s="refreshClock" @endif
>
    <section class="flex flex-col gap-4">
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" wire:click="previousDay" class="rounded-md border border-stone-300 bg-white px-3 py-1.5 text-sm">‹</button>
            <p class="min-w-32 text-center text-lg font-medium">{{ $this->board['date_text'] }}</p>
            <button type="button" wire:click="nextDay" class="rounded-md border border-stone-300 bg-white px-3 py-1.5 text-sm">›</button>
            <button type="button" wire:click="goToday" class="rounded-md border border-stone-300 bg-white px-3 py-1.5 text-sm">今日</button>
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
                                'bg-sky-100' => $selectedTaskId === $task->id,
                                'hover:bg-stone-50' => $selectedTaskId !== $task->id,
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

        <div class="flex flex-wrap gap-6 text-sm">
            <p>稼働 <span class="font-medium">{{ $this->board['work_total'] }}</span></p>
            <p class="text-amber-800">休憩 <span class="font-medium">{{ $this->board['break_total'] }}</span></p>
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
                            ])
                        >
                            <td class="px-3 py-2">{{ $row['start'] }}</td>
                            <td class="px-3 py-2">{{ $row['end'] }}</td>
                            <td @class(['px-3 py-2', 'text-amber-800' => $row['is_break']])>{{ $row['content'] }}</td>
                            <td class="px-3 py-2 text-right">{{ $row['duration'] }}</td>
                            <td class="px-3 py-2">{{ $row['memo'] }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-3 py-8 text-center text-stone-500">この日の区間はありません。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <aside class="rounded-lg border border-stone-200 bg-white p-4">
        <h2 class="text-lg font-medium">この日の案件</h2>
        @if ($this->board['project_times'] === [])
            <p class="mt-4 text-sm text-stone-500">この日の案件別の実績はありません。</p>
        @else
            <div class="mt-4 grid grid-cols-[minmax(0,1fr)_4.5rem] gap-2 text-sm text-stone-500">
                <p>案件</p>
                <p>実績</p>
            </div>
            <div class="mt-2 flex flex-col gap-2">
                @foreach ($this->board['project_times'] as $projectTime)
                    <div class="grid grid-cols-[minmax(0,1fr)_4.5rem] gap-2 text-sm" wire:key="{{ $projectTime['id'] }}">
                        <p>{{ $projectTime['name'] }}</p>
                        <p class="font-medium">{{ $projectTime['actual'] }}</p>
                    </div>
                @endforeach
            </div>
            <div class="mt-4 grid grid-cols-[minmax(0,1fr)_4.5rem] gap-2 border-t border-stone-100 pt-3 text-sm">
                <p class="font-medium">稼働</p>
                <p class="font-medium">{{ $this->board['actual_work_total'] }}</p>
            </div>
        @endif
    </aside>
</div>
