<div class="flex flex-col gap-6">
    <h1 class="text-2xl font-semibold">タスク管理</h1>

    @if ($actionError !== '')
        <p class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $actionError }}</p>
    @endif

    @unless ($showCreateForm)
        <div>
            <button type="button" wire:click="openCreateForm" class="rounded-md bg-stone-900 px-4 py-2 text-sm text-white">新しいタスク</button>
        </div>
    @endunless

    @if ($showCreateForm)
        <form wire:submit="save" class="rounded-lg border border-stone-200 bg-white p-4">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-lg font-medium">新しいタスク</h2>
                <button type="button" wire:click="closeCreateForm" class="text-sm text-stone-500">閉じる</button>
            </div>

            <label class="mt-4 block text-sm text-stone-600">案件</label>
            <select wire:model="projectId" class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2">
                <option value="">選択してください</option>
                @foreach ($choiceProjects as $project)
                    <option value="{{ $project->id }}">{{ $project->name }}</option>
                @endforeach
            </select>
            @error('projectId')
                <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
            @enderror

            <label class="mt-3 block text-sm text-stone-600">タスク名</label>
            <input type="text" wire:model="name" class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2">
            @error('name')
                <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
            @enderror

            <label class="mt-3 block text-sm text-stone-600">予定</label>
            <input type="text" wire:model="planned" placeholder="5:00" class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2">
            @error('planned')
                <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
            @enderror

            <label class="mt-3 block text-sm text-stone-600">状態</label>
            <select wire:model="status" class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2">
                @foreach ($statuses as $taskStatus)
                    <option value="{{ $taskStatus->value }}">{{ $taskStatus->value }}</option>
                @endforeach
            </select>

            <button type="submit" class="mt-4 rounded-md bg-stone-900 px-4 py-2 text-sm text-white">追加</button>
        </form>
    @endif

    @if ($editingId !== '')
        <form wire:submit="update" class="rounded-lg border border-sky-200 bg-white p-4">
            <h2 class="text-lg font-medium">タスクを編集</h2>
            <label class="mt-3 block text-sm text-stone-600">案件</label>
            <select wire:model="editProjectId" class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2">
                <option value="">選択してください</option>
                @foreach ($choiceProjects as $project)
                    <option value="{{ $project->id }}">{{ $project->name }}</option>
                @endforeach
            </select>
            @error('editProjectId')
                <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
            @enderror

            <label class="mt-3 block text-sm text-stone-600">タスク名</label>
            <input type="text" wire:model="editName" class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2">
            @error('editName')
                <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
            @enderror

            <label class="mt-3 block text-sm text-stone-600">予定</label>
            <input type="text" wire:model="editPlanned" placeholder="5:00" class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2">
            @error('editPlanned')
                <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
            @enderror

            <label class="mt-3 block text-sm text-stone-600">状態</label>
            <select wire:model="editStatus" class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2">
                @foreach ($statuses as $taskStatus)
                    <option value="{{ $taskStatus->value }}">{{ $taskStatus->value }}</option>
                @endforeach
            </select>

            <div class="mt-4 flex flex-wrap gap-2">
                <button type="submit" class="rounded-md bg-stone-900 px-4 py-2 text-sm text-white">保存</button>
                <button type="button" wire:click="cancelEdit" class="rounded-md border border-stone-300 bg-white px-4 py-2 text-sm">キャンセル</button>
            </div>
        </form>
    @endif

    <div class="flex flex-wrap items-end gap-4">
        <div>
            <label class="block text-sm text-stone-600">表示する案件</label>
            <select wire:model.live="filterProjectId" class="mt-1 rounded-md border border-stone-300 px-3 py-2 text-sm">
                <option value="">すべての案件</option>
                @foreach ($projects as $project)
                    <option value="{{ $project->id }}">{{ $project->name }}</option>
                @endforeach
            </select>
        </div>
        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" wire:model.live="showCompleted">
            完了も表示
        </label>
    </div>

    <p class="text-sm text-stone-500">累計と今月は、記録した作業時間です。計測中の分も含まれます。着手開始日と最終着手日は、そのタスクの区間がある業務日です。</p>

    <div class="overflow-x-auto rounded-lg border border-stone-200 bg-white">
        <table class="w-full text-left text-sm">
            <thead class="bg-stone-50 text-stone-500">
                <tr>
                    <th class="px-3 py-2 font-normal">タスク</th>
                    <th class="px-3 py-2 font-normal">案件</th>
                    <th class="px-3 py-2 font-normal">予定</th>
                    <th class="px-3 py-2 font-normal">累計</th>
                    <th class="px-3 py-2 font-normal">今月</th>
                    <th class="px-3 py-2 font-normal">着手開始日</th>
                    <th class="px-3 py-2 font-normal">最終着手日</th>
                    <th class="px-3 py-2 font-normal">状態</th>
                    <th class="px-3 py-2 font-normal"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($tasks as $task)
                    <tr class="border-t border-stone-100" wire:key="{{ $task->id }}">
                        <td class="px-3 py-2">{{ $task->name }}</td>
                        <td class="px-3 py-2">{{ $task->project?->name }}</td>
                        <td class="px-3 py-2">{{ $task->planned_minutes === null ? '未設定' : $formatter->duration($task->planned_minutes) }}</td>
                        <td class="px-3 py-2">{{ $summaries[$task->id]['total'] }}</td>
                        <td class="px-3 py-2">{{ $summaries[$task->id]['month'] }}</td>
                        <td class="px-3 py-2">{{ $summaries[$task->id]['first_worked'] }}</td>
                        <td class="px-3 py-2">{{ $summaries[$task->id]['last_worked'] }}</td>
                        <td class="px-3 py-2">{{ $task->status->value }}</td>
                        <td class="px-3 py-2">
                            <div class="flex flex-wrap justify-end gap-2">
                                <a href="{{ route('tasks.history', $task) }}" class="text-sm text-sky-700">実績</a>
                                <button type="button" wire:click="moveUp('{{ $task->id }}')" class="text-sm text-stone-600">上へ</button>
                                <button type="button" wire:click="moveDown('{{ $task->id }}')" class="text-sm text-stone-600">下へ</button>
                                <button type="button" wire:click="startEdit('{{ $task->id }}')" class="text-sm text-sky-700">編集</button>
                                <button
                                    type="button"
                                    wire:click="delete('{{ $task->id }}')"
                                    wire:confirm="このタスクを削除します。よろしいですか。"
                                    class="text-sm text-red-700"
                                >
                                    削除
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="px-3 py-8 text-center text-stone-500">タスクはまだありません。</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
