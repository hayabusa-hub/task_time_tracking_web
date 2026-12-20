<div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-lg font-medium">{{ $this->report['project'] }}　{{ $this->report['month_text'] }}</h1>
        <a href="{{ route('month', ['month' => $this->month]) }}" class="text-sm text-sky-700">月次へ戻る</a>
    </div>
    <p class="text-sm text-stone-500">内訳は、その月のタスクと共通項目の合計です。時間の多い順に並びます。日をまたぐ区間は、始めた業務日に入っています。</p>

    <div class="grid gap-4 lg:grid-cols-[18rem_minmax(0,1fr)]">
        <section class="rounded-lg border border-stone-200 bg-white">
            <h2 class="border-b border-stone-100 px-3 py-2 text-sm text-stone-500">内訳</h2>
            @if ($this->report['summary'] === [])
                <p class="px-3 py-6 text-sm text-stone-500">この月の内訳はありません。</p>
            @else
                <table class="w-full text-left text-sm">
                    <thead class="text-stone-500">
                        <tr>
                            <th class="px-3 py-2 font-normal">内容</th>
                            <th class="px-3 py-2 text-right font-normal">時間</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->report['summary'] as $item)
                            <tr class="border-t border-stone-100" wire:key="{{ $item['name'] }}">
                                <td class="px-3 py-2">{{ $item['name'] }}</td>
                                <td class="px-3 py-2 text-right">{{ $item['duration'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <section class="overflow-hidden rounded-lg border border-stone-200 bg-white">
            <h2 class="border-b border-stone-100 px-3 py-2 text-sm text-stone-500">区間</h2>
            @if ($this->report['rows'] === [])
                <p class="px-3 py-8 text-center text-sm text-stone-500">この月の区間はありません。</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full text-left text-sm">
                        <thead class="bg-stone-50 text-stone-500">
                            <tr>
                                <th class="px-3 py-2 font-normal">日付</th>
                                <th class="px-3 py-2 font-normal">開始</th>
                                <th class="px-3 py-2 font-normal">終了</th>
                                <th class="px-3 py-2 font-normal">内容</th>
                                <th class="px-3 py-2 text-right font-normal">時間</th>
                                <th class="px-3 py-2 font-normal">メモ</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($this->report['rows'] as $row)
                                <tr @class(['border-t border-stone-100', 'bg-sky-50' => $row['is_open']]) wire:key="{{ $row['id'] }}">
                                    <td class="px-3 py-2">{{ $row['date'] }}</td>
                                    <td class="px-3 py-2">{{ $row['start'] }}</td>
                                    <td class="px-3 py-2">{{ $row['end'] }}</td>
                                    <td class="px-3 py-2">{{ $row['content'] }}</td>
                                    <td class="px-3 py-2 text-right">{{ $row['duration'] }}</td>
                                    <td class="px-3 py-2">{{ $row['memo'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="border-t border-stone-100 px-3 py-3 text-sm font-medium">合計　{{ $this->report['total'] }}</p>
            @endif
        </section>
    </div>
</div>
