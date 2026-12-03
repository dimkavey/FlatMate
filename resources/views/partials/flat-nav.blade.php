{{-- Nawigacja między modułami mieszkania --}}
@php
    $flatNavItems = [
        ['route' => 'expenses.index', 'label' => 'Rozliczenia', 'match' => 'expenses.*'],
        ['route' => 'tasks.index', 'label' => 'Zadania', 'match' => 'tasks.*'],
        ['route' => 'announcements.index', 'label' => 'Ogłoszenia', 'match' => 'announcements.*'],
        ['route' => 'calendar.index', 'label' => 'Kalendarz', 'match' => 'calendar.*'],
    ];
@endphp
<nav aria-label="Moduły mieszkania" class="mt-6 flex flex-wrap gap-2">
    @foreach ($flatNavItems as $item)
        @php $isActive = request()->routeIs($item['match']); @endphp
        <a
            href="{{ route($item['route']) }}"
            @if($isActive) aria-current="page" @endif
            class="rounded-xl border px-4 py-2 text-sm font-semibold transition {{ $isActive
                ? 'border-indigo-500/60 bg-indigo-600 text-white shadow-lg shadow-indigo-600/25'
                : 'border-slate-800 bg-slate-900/80 text-slate-300 hover:border-slate-700 hover:bg-slate-800 hover:text-white' }}"
        >
            {{ $item['label'] }}
        </a>
    @endforeach
</nav>
