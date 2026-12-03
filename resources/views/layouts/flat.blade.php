<!DOCTYPE html>
<html lang="pl" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title') — FlatMate</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#090d16] text-slate-100 antialiased selection:bg-indigo-500/30 selection:text-indigo-200">
    <div class="pointer-events-none fixed inset-0 overflow-hidden">
        <div class="absolute -top-32 left-1/2 h-80 w-[36rem] -translate-x-1/2 rounded-full bg-indigo-600/15 blur-3xl"></div>
    </div>

    <div class="relative mx-auto flex min-h-screen max-w-6xl flex-col px-4 py-8 sm:px-6 lg:px-8">
        <!-- Górny pasek -->
        <header class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-800/80 pb-6">
            <a href="{{ route('expenses.index') }}" class="group inline-flex items-center gap-3">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-indigo-600 text-sm font-bold tracking-tight text-white shadow-lg shadow-indigo-600/30 transition group-hover:bg-indigo-500">
                    FM
                </span>
                <div>
                    <span class="text-lg font-bold tracking-tight text-white">FlatMate</span>
                    @isset($flat)
                        <span class="ml-2 rounded-full border border-indigo-500/30 bg-indigo-500/10 px-2.5 py-0.5 text-xs font-medium text-indigo-300">
                            {{ $flat->name }}
                        </span>
                    @endisset
                </div>
            </a>

            <div class="flex items-center gap-3">
                <span class="hidden text-sm text-slate-400 sm:inline">{{ Auth::user()->name ?? '' }}</span>
                <a href="{{ route('flats.setup') }}" class="rounded-lg border border-slate-800 bg-slate-900/80 px-3.5 py-2 text-xs font-medium text-slate-300 transition hover:border-slate-700 hover:bg-slate-800 hover:text-white">
                    Ustawienia mieszkania
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="rounded-lg border border-slate-800 bg-slate-900/80 px-3.5 py-2 text-xs font-medium text-slate-300 transition hover:border-slate-700 hover:bg-slate-800 hover:text-white">
                        Wyloguj się
                    </button>
                </form>
            </div>
        </header>

        @include('partials.flat-nav')

        <!-- Nagłówek strony -->
        <div class="mt-8 flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
            <div>
                <h1 class="text-3xl font-extrabold tracking-tight text-white">@yield('heading')</h1>
                <p class="mt-1.5 text-sm text-slate-400">@yield('subheading')</p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                @yield('header-actions')
            </div>
        </div>

        @if (session('success'))
            <div role="status" class="mt-6 rounded-xl border border-emerald-500/30 bg-emerald-950/40 px-4 py-3 text-sm text-emerald-200">
                {{ session('success') }}
            </div>
        @endif

        @if ($errors->any())
            <div role="alert" class="mt-6 rounded-xl border border-rose-500/30 bg-rose-950/40 p-4 text-sm text-rose-200">
                <p class="font-semibold text-rose-300">Popraw błędy w formularzu:</p>
                <ul class="mt-1.5 list-inside list-disc space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <main class="mt-8 flex-1 space-y-6">
            @yield('content')
        </main>

        <footer class="mt-12 border-t border-slate-800/80 pt-6 text-center text-xs text-slate-500">
            FlatMate — wspólne mieszkanie bez chaosu
        </footer>
    </div>
</body>
</html>
