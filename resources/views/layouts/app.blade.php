<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">

        <title>{{ $title ?? config('app.name') }}</title>

        @fonts

        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @endif

        @livewireStyles
    </head>
    <body class="min-h-screen bg-stone-100 text-stone-900 antialiased">
        <header class="border-b border-stone-200 bg-white">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-3">
                <a href="{{ route('daily') }}" class="text-lg font-semibold">実績入力</a>
                <nav class="flex flex-wrap gap-2 text-sm">
                    <a href="{{ route('daily') }}" class="rounded-md px-3 py-1.5 hover:bg-stone-100">実績</a>
                    <a href="{{ route('month') }}" class="rounded-md px-3 py-1.5 hover:bg-stone-100">月次</a>
                    <a href="{{ route('projects') }}" class="rounded-md px-3 py-1.5 hover:bg-stone-100">案件管理</a>
                    <a href="{{ route('tasks') }}" class="rounded-md px-3 py-1.5 hover:bg-stone-100">タスク管理</a>
                    <a href="{{ route('activities') }}" class="rounded-md px-3 py-1.5 hover:bg-stone-100">共通項目</a>
                </nav>
            </div>
        </header>

        <main class="mx-auto max-w-6xl px-4 py-6">
            {{ $slot }}
        </main>

        @livewireScripts
    </body>
</html>
