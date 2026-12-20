<div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-lg font-medium">{{ $this->history['title'] }}</h1>
        <a href="{{ route('tasks') }}" class="text-sm text-sky-700">タスク管理へ戻る</a>
    </div>
    <p class="text-sm text-stone-500">このタスクに付けた区間です。合計は、タスク管理の累計と同じです。日をまたぐ区間は、始めた業務日に入っています。</p>

    @if ($this->history['rows'] === [])
        <p class="rounded-lg border border-stone-200 bg-white px-3 py-8 text-center text-sm text-stone-500">このタスクの区間はありません。</p>
    @else
        <div class="overflow-hidden rounded-lg border border-stone-200 bg-white">
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="bg-stone-50 text-stone-500">
                        <tr>
                            <th class="px-3 py-2 font-normal">日付</th>
                            <th class="px-3 py-2 font-normal">開始</th>
                            <th class="px-3 py-2 font-normal">終了</th>
                            <th class="px-3 py-2 text-right font-normal">時間</th>
                            <th class="px-3 py-2 font-normal">メモ</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->history['rows'] as $row)
                            <tr @class(['border-t border-stone-100', 'bg-sky-50' => $row['is_open']]) wire:key="{{ $row['id'] }}">
                                <td class="px-3 py-2">{{ $row['date'] }}</td>
                                <td class="px-3 py-2">{{ $row['start'] }}</td>
                                <td class="px-3 py-2">{{ $row['end'] }}</td>
                                <td class="px-3 py-2 text-right">{{ $row['duration'] }}</td>
                                <td class="px-3 py-2">{{ $row['memo'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="border-t border-stone-100 px-3 py-3 text-sm font-medium">合計　{{ $this->history['total'] }}</p>
        </div>
    @endif
</div>
