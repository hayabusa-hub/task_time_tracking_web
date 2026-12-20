<div class="flex flex-col gap-6">
    <h1 class="text-2xl font-semibold">案件管理</h1>

    <form wire:submit="save" class="rounded-lg border border-stone-200 bg-white p-4">
        <label class="block text-sm text-stone-600">案件名</label>
        <input type="text" wire:model="name" class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2">
        @error('name')
            <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
        @enderror
        <label class="mt-3 flex items-center gap-2 text-sm">
            <input type="checkbox" wire:model="unused">
            使用しない
        </label>
        <button type="submit" class="mt-4 rounded-md bg-stone-900 px-4 py-2 text-sm text-white">追加</button>
    </form>

    <div class="overflow-hidden rounded-lg border border-stone-200 bg-white">
        <table class="w-full text-left text-sm">
            <thead class="bg-stone-50 text-stone-500">
                <tr>
                    <th class="px-3 py-2 font-normal">案件</th>
                    <th class="px-3 py-2 font-normal">状態</th>
                    <th class="px-3 py-2 font-normal"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($projects as $project)
                    <tr class="border-t border-stone-100" wire:key="{{ $project->id }}">
                        <td class="px-3 py-2">{{ $project->name }}</td>
                        <td class="px-3 py-2">{{ $project->unused ? '使用しない' : '' }}</td>
                        <td class="px-3 py-2 text-right">
                            <button type="button" wire:click="toggleUnused('{{ $project->id }}')" class="text-sm text-sky-700">
                                {{ $project->unused ? '使用する' : '使用しない' }}
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="px-3 py-8 text-center text-stone-500">案件はまだありません。</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
