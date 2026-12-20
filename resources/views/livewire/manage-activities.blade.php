<div class="flex flex-col gap-6">
    <h1 class="text-2xl font-semibold">共通項目</h1>

    @if ($actionError !== '')
        <p class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $actionError }}</p>
    @endif

    <form wire:submit="save" class="rounded-lg border border-stone-200 bg-white p-4">
        <label class="block text-sm text-stone-600">項目名</label>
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

    @if ($editingId !== '')
        <form wire:submit="update" class="rounded-lg border border-sky-200 bg-white p-4">
            <h2 class="text-lg font-medium">共通項目を編集</h2>
            <label class="mt-3 block text-sm text-stone-600">項目名</label>
            <input type="text" wire:model="editName" class="mt-1 w-full rounded-md border border-stone-300 px-3 py-2">
            @error('editName')
                <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
            @enderror
            <label class="mt-3 flex items-center gap-2 text-sm">
                <input type="checkbox" wire:model="editUnused">
                使用しない
            </label>
            <div class="mt-4 flex flex-wrap gap-2">
                <button type="submit" class="rounded-md bg-stone-900 px-4 py-2 text-sm text-white">保存</button>
                <button type="button" wire:click="cancelEdit" class="rounded-md border border-stone-300 bg-white px-4 py-2 text-sm">キャンセル</button>
            </div>
        </form>
    @endif

    <label class="flex items-center gap-2 text-sm">
        <input type="checkbox" wire:model.live="showUnused">
        使用しない項目も表示
    </label>

    <div class="overflow-hidden rounded-lg border border-stone-200 bg-white">
        <table class="w-full text-left text-sm">
            <thead class="bg-stone-50 text-stone-500">
                <tr>
                    <th class="px-3 py-2 font-normal">項目</th>
                    <th class="px-3 py-2 font-normal">状態</th>
                    <th class="px-3 py-2 font-normal"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($activities as $activity)
                    <tr class="border-t border-stone-100" wire:key="{{ $activity->id }}">
                        <td class="px-3 py-2">{{ $activity->name }}</td>
                        <td class="px-3 py-2">{{ $activity->unused ? '使用しない' : '' }}</td>
                        <td class="px-3 py-2">
                            <div class="flex flex-wrap justify-end gap-2">
                                <button type="button" wire:click="moveUp('{{ $activity->id }}')" class="text-sm text-stone-600">上へ</button>
                                <button type="button" wire:click="moveDown('{{ $activity->id }}')" class="text-sm text-stone-600">下へ</button>
                                <button type="button" wire:click="startEdit('{{ $activity->id }}')" class="text-sm text-sky-700">編集</button>
                                <button type="button" wire:click="toggleUnused('{{ $activity->id }}')" class="text-sm text-sky-700">
                                    {{ $activity->unused ? '使用する' : '使用しない' }}
                                </button>
                                <button
                                    type="button"
                                    wire:click="delete('{{ $activity->id }}')"
                                    wire:confirm="この共通項目を削除します。よろしいですか。"
                                    class="text-sm text-red-700"
                                >
                                    削除
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="px-3 py-8 text-center text-stone-500">共通項目はまだありません。</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
