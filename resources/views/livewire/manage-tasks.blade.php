<div class="flex flex-col gap-6">
    <h1 class="text-2xl font-semibold">タスク管理</h1>

    <form wire:submit="save" class="rounded-lg border border-stone-200 bg-white p-4">
        <label class="block text-sm text-stone-600">案件</label>
        <select wire:model.live="projectId" class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2">
            <option value="">選択してください</option>
            @foreach ($projects as $project)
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

        <label class="mt-3 block text-sm text-stone-600">状態</label>
        <select wire:model="status" class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2">
            @foreach ($statuses as $taskStatus)
                <option value="{{ $taskStatus->value }}">{{ $taskStatus->value }}</option>
            @endforeach
        </select>

        <button type="submit" class="mt-4 rounded-md bg-stone-900 px-4 py-2 text-sm text-white">追加</button>
    </form>

    <div class="overflow-hidden rounded-lg border border-stone-200 bg-white">
        <table class="w-full text-left text-sm">
            <thead class="bg-stone-50 text-stone-500">
                <tr>
                    <th class="px-3 py-2 font-normal">タスク</th>
                    <th class="px-3 py-2 font-normal">案件</th>
                    <th class="px-3 py-2 font-normal">状態</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($tasks as $task)
                    <tr class="border-t border-stone-100" wire:key="{{ $task->id }}">
                        <td class="px-3 py-2">{{ $task->name }}</td>
                        <td class="px-3 py-2">{{ $task->project?->name }}</td>
                        <td class="px-3 py-2">{{ $task->status->value }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="px-3 py-8 text-center text-stone-500">タスクはまだありません。</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
