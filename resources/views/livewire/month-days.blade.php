<div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-lg font-medium">日別　{{ $this->table['month_text'] }}</h1>
        <a href="{{ route('month', ['month' => $this->table['month']]) }}" class="text-sm text-sky-700">月次へ戻る</a>
    </div>
    <p class="text-sm text-stone-500">実績がある日だけを並べています。左のまとまりが実績、右のまとまりが丸めです。一番下の稼働は、各案件の合計です。丸めを入力していないマスは、実績と同じです。</p>

    @if ($this->table['rows'] === [])
        <p class="rounded-lg border border-stone-200 bg-white px-3 py-8 text-center text-sm text-stone-500">この月の実績はありません。</p>
    @else
        <div class="overflow-x-auto rounded-lg border border-stone-200 bg-white">
            <table class="min-w-full text-left text-sm">
                <thead class="bg-stone-50 text-stone-500">
                    <tr>
                        <th class="sticky left-0 bg-stone-50 px-3 py-2 font-normal">日付</th>
                        @foreach ($this->table['projects'] as $project)
                            <th class="px-3 py-2 text-right font-normal" wire:key="actual-{{ $project['id'] }}">
                                <span class="block text-xs">実績</span>
                                <span class="block">{{ $project['name'] }}</span>
                            </th>
                        @endforeach
                        @foreach ($this->table['projects'] as $project)
                            <th class="px-3 py-2 text-right font-normal" wire:key="round-{{ $project['id'] }}">
                                <span class="block text-xs">丸め</span>
                                <span class="block">{{ $project['name'] }}</span>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($this->table['rows'] as $row)
                        <tr @class(['border-t border-stone-100', 'font-medium' => $row['is_total']]) wire:key="{{ $row['date'] }}">
                            <td class="sticky left-0 bg-white px-3 py-2">{{ $row['date'] }}</td>
                            @foreach ($row['cells'] as $cell)
                                <td class="px-3 py-2 text-right">{{ $cell['actual'] }}</td>
                            @endforeach
                            @foreach ($row['cells'] as $cell)
                                <td class="px-3 py-2 text-right">{{ $cell['rounded'] }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
