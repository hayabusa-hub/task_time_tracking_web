<div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-center gap-2">
        <button type="button" wire:click="previousMonth" class="rounded-md border border-stone-300 bg-white px-3 py-1.5 text-sm">‹</button>
        <p class="min-w-32 text-center text-lg font-medium">{{ $this->report['month_text'] }}</p>
        <button type="button" wire:click="nextMonth" class="rounded-md border border-stone-300 bg-white px-3 py-1.5 text-sm">›</button>
        <button
            type="button"
            wire:click="thisMonth"
            @disabled($this->isThisMonth)
            class="rounded-md border border-stone-300 bg-white px-3 py-1.5 text-sm disabled:border-stone-200 disabled:bg-stone-50 disabled:text-stone-400"
        >今月</button>
        <a href="{{ route('month.days', ['month' => $this->report['month']]) }}" class="rounded-md border border-stone-300 bg-white px-3 py-1.5 text-sm">日別</a>
    </div>

    <p class="text-sm text-stone-500">実績は、その月の業務日に入った区間の合計です。丸めは、入力した値です。入力していない日は実績と同じです。残業は、1日8時間を超えた分を日ごとに足しています。</p>

    @if ($this->report['lines'] === [])
        <p class="rounded-lg border border-stone-200 bg-white px-3 py-8 text-center text-sm text-stone-500">この月の実績はありません。</p>
    @else
        <div class="overflow-hidden rounded-lg border border-stone-200 bg-white">
            <table class="w-full text-left text-sm">
                <thead class="bg-stone-50 text-stone-500">
                    <tr>
                        <th class="px-3 py-2 font-normal">案件</th>
                        <th class="px-3 py-2 text-right font-normal">実績</th>
                        <th class="px-3 py-2 text-right font-normal">丸め</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($this->report['lines'] as $line)
                        <tr class="border-t border-stone-100" wire:key="{{ $line['id'] }}">
                            <td class="px-3 py-2">
                                <a href="{{ route('month.project', ['project' => $line['id'], 'month' => $this->report['month']]) }}" class="text-sky-700">{{ $line['name'] }}</a>
                            </td>
                            <td class="px-3 py-2 text-right font-medium">{{ $line['actual'] }}</td>
                            <td class="px-3 py-2 text-right font-medium">{{ $line['rounded'] }}</td>
                        </tr>
                    @endforeach
                    <tr class="border-t border-stone-200">
                        <td class="px-3 py-2 font-medium">合計</td>
                        <td class="px-3 py-2 text-right font-medium">{{ $this->report['actual_total'] }}</td>
                        <td class="px-3 py-2 text-right font-medium">{{ $this->report['round_total'] }}</td>
                    </tr>
                    <tr>
                        <td class="px-3 py-2 font-medium">残業</td>
                        <td class="px-3 py-2 text-right font-medium">{{ $this->report['actual_overtime'] }}</td>
                        <td class="px-3 py-2 text-right font-medium">{{ $this->report['round_overtime'] }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    @endif
</div>
