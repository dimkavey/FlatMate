@extends('layouts.flat')

@php
    $isAdmin = (bool) Auth::user()?->is_admin;
    $today = \Carbon\CarbonImmutable::today();
    $weekdayNames = ['Pon', 'Wt', 'Śr', 'Czw', 'Pt', 'Sob', 'Nd'];
    $defaultStart = $month->isSameMonth($today)
        ? $today->setTime(18, 0)
        : $month->setTime(18, 0);
@endphp

@section('title', 'Kalendarz')
@section('heading')
    Wspólny <span class="text-indigo-400">kalendarz</span>
@endsection
@section('subheading', 'Wydarzenia mieszkańców, terminy zadań i płatności w jednym miejscu.')

@section('content')
    <div class="grid gap-6 xl:grid-cols-[minmax(0,3fr)_minmax(0,1fr)]">
        {{-- Siatka miesiąca --}}
        <section class="fm-card p-5 sm:p-6" aria-labelledby="month-heading">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="month-heading" class="text-xl font-bold capitalize text-white">
                    {{ $month->locale('pl')->isoFormat('MMMM YYYY') }}
                </h2>
                <div class="flex items-center gap-1.5">
                    <a href="{{ route('calendar.index', ['month' => $month->subMonth()->format('Y-m')]) }}" class="fm-btn-ghost" aria-label="Poprzedni miesiąc">←</a>
                    <a href="{{ route('calendar.index') }}" class="fm-btn-ghost">Dziś</a>
                    <a href="{{ route('calendar.index', ['month' => $month->addMonth()->format('Y-m')]) }}" class="fm-btn-ghost" aria-label="Następny miesiąc">→</a>
                </div>
            </div>

            <div class="mt-3 flex flex-wrap gap-3 text-xs text-slate-400">
                <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-indigo-500"></span>Wydarzenie</span>
                <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-emerald-500"></span>Zadanie</span>
                <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-amber-500"></span>Termin płatności</span>
            </div>

            <div class="mt-4 overflow-x-auto">
                <table class="w-full min-w-[640px] table-fixed border-separate border-spacing-1">
                    <thead>
                        <tr>
                            @foreach($weekdayNames as $name)
                                <th scope="col" class="pb-1 text-center text-xs font-bold uppercase tracking-wider text-slate-500">{{ $name }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($weeks as $week)
                            <tr>
                                @foreach($week as $day)
                                    @php
                                        $key = $day->toDateString();
                                        $dayEvents = $itemsByDay[$key]['events'] ?? [];
                                        $dayTasks = $itemsByDay[$key]['tasks'] ?? [];
                                        $dayBills = $itemsByDay[$key]['bills'] ?? [];
                                        $inMonth = $day->isSameMonth($month);
                                        $isToday = $day->isSameDay($today);
                                        $allItems = count($dayEvents) + count($dayTasks) + count($dayBills);
                                        $shown = 0;
                                    @endphp
                                    <td class="h-28 rounded-lg border align-top {{ $isToday ? 'border-indigo-500/60 bg-indigo-950/30' : ($inMonth ? 'border-slate-800 bg-slate-950/40' : 'border-slate-900 bg-slate-950/10') }} p-1.5">
                                        <div class="flex items-center justify-between">
                                            <span class="flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold {{ $isToday ? 'bg-indigo-600 text-white' : ($inMonth ? 'text-slate-200' : 'text-slate-600') }}">
                                                {{ $day->day }}
                                            </span>
                                        </div>
                                        <ul class="mt-1 space-y-0.5">
                                            @foreach($dayEvents as $event)
                                                @if($shown++ < 3)
                                                    <li class="truncate rounded bg-indigo-500/20 px-1.5 py-0.5 text-[11px] font-medium text-indigo-200" title="{{ $event->title }} — {{ $event->starts_at->format('H:i') }}">
                                                        @if($event->starts_at->isSameDay($day)){{ $event->starts_at->format('H:i') }} @endif{{ $event->title }}
                                                    </li>
                                                @endif
                                            @endforeach
                                            @foreach($dayTasks as $task)
                                                @if($shown++ < 3)
                                                    <li class="truncate rounded px-1.5 py-0.5 text-[11px] font-medium {{ $task->isDone() ? 'bg-emerald-500/10 text-emerald-400/70 line-through' : 'bg-emerald-500/20 text-emerald-200' }}" title="{{ $task->title }}{{ $task->assignee ? ' — ' . $task->assignee->name : '' }}">
                                                        {{ $task->title }}
                                                    </li>
                                                @endif
                                            @endforeach
                                            @foreach($dayBills as $bill)
                                                @if($shown++ < 3)
                                                    <li class="truncate rounded bg-amber-500/20 px-1.5 py-0.5 text-[11px] font-medium text-amber-200" title="Termin płatności: {{ $bill->title }}">
                                                        💳 {{ $bill->title }}
                                                    </li>
                                                @endif
                                            @endforeach
                                            @if($allItems > 3)
                                                <li class="px-1.5 text-[10px] text-slate-400">+ {{ $allItems - 3 }} więcej</li>
                                            @endif
                                        </ul>
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <aside class="space-y-6">
            {{-- Nowe wydarzenie --}}
            <section class="fm-card p-6" aria-labelledby="new-event-heading">
                <h2 id="new-event-heading" class="text-sm font-bold uppercase tracking-wider text-white">Nowe wydarzenie</h2>
                <form action="{{ route('events.store') }}" method="POST" class="mt-4 space-y-4">
                    @csrf
                    <div>
                        <label for="ev-title" class="fm-label">Nazwa</label>
                        <input id="ev-title" type="text" name="title" value="{{ old('title') }}" required maxlength="255" placeholder="np. Wspólna kolacja" class="fm-input">
                    </div>
                    <div>
                        <label for="ev-start" class="fm-label">Początek</label>
                        <input id="ev-start" type="datetime-local" name="starts_at" value="{{ old('starts_at', $defaultStart->format('Y-m-d\TH:i')) }}" required class="fm-input">
                    </div>
                    <div>
                        <label for="ev-end" class="fm-label">Koniec (opcjonalnie)</label>
                        <input id="ev-end" type="datetime-local" name="ends_at" value="{{ old('ends_at') }}" class="fm-input">
                    </div>
                    <div>
                        <label for="ev-location" class="fm-label">Miejsce (opcjonalnie)</label>
                        <input id="ev-location" type="text" name="location" value="{{ old('location') }}" maxlength="255" placeholder="np. Salon" class="fm-input">
                    </div>
                    <div>
                        <label for="ev-desc" class="fm-label">Opis (opcjonalnie)</label>
                        <textarea id="ev-desc" name="description" rows="3" maxlength="2000" class="fm-input">{{ old('description') }}</textarea>
                    </div>
                    <button type="submit" class="fm-btn-primary w-full">Dodaj do kalendarza</button>
                </form>
            </section>

            {{-- Nadchodzące wydarzenia --}}
            <section class="fm-card p-6" aria-labelledby="upcoming-heading">
                <h2 id="upcoming-heading" class="text-sm font-bold uppercase tracking-wider text-white">Nadchodzące</h2>
                @if($upcomingEvents->isEmpty())
                    <p class="mt-3 text-sm text-slate-400">Brak zaplanowanych wydarzeń.</p>
                @else
                    <ul class="mt-4 space-y-3">
                        @foreach($upcomingEvents as $event)
                            @php $canManage = $isAdmin || (int) $event->user_id === (int) Auth::id(); @endphp
                            <li class="rounded-xl border border-slate-800 bg-slate-950/40 p-3">
                                <div class="flex items-start gap-3">
                                    <div class="flex w-11 shrink-0 flex-col items-center rounded-lg border border-indigo-500/30 bg-indigo-500/10 py-1">
                                        <span class="text-[10px] font-bold uppercase text-indigo-300">{{ $event->starts_at->locale('pl')->isoFormat('MMM') }}</span>
                                        <span class="text-lg font-extrabold leading-none text-white">{{ $event->starts_at->day }}</span>
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-sm font-semibold text-white">{{ $event->title }}</p>
                                        <p class="text-xs text-slate-400">
                                            {{ $event->starts_at->locale('pl')->isoFormat('dddd, HH:mm') }}
                                            @if($event->ends_at) – {{ $event->ends_at->isSameDay($event->starts_at) ? $event->ends_at->format('H:i') : $event->ends_at->locale('pl')->isoFormat('D MMM, HH:mm') }}@endif
                                            @if($event->location) · {{ $event->location }}@endif
                                        </p>
                                        @if($event->description)
                                            <p class="mt-1 text-xs text-slate-300">{{ $event->description }}</p>
                                        @endif
                                        <p class="mt-1 text-[11px] text-slate-500">Dodał(a): {{ $event->user?->name ?? 'były mieszkaniec' }}</p>
                                    </div>
                                </div>

                                @if($canManage)
                                    <div class="mt-3 flex gap-1.5">
                                        <details class="relative">
                                            <summary class="fm-btn-ghost cursor-pointer list-none">Edytuj</summary>
                                            <form action="{{ route('events.update', $event) }}" method="POST" class="absolute left-0 z-20 mt-2 w-72 space-y-3 rounded-xl border border-slate-700 bg-[#0f1523] p-4 shadow-2xl shadow-black/60">
                                                @csrf
                                                @method('PATCH')
                                                <div>
                                                    <label class="fm-label" for="ev-title-{{ $event->id }}">Nazwa</label>
                                                    <input id="ev-title-{{ $event->id }}" type="text" name="title" value="{{ $event->title }}" required maxlength="255" class="fm-input">
                                                </div>
                                                <div>
                                                    <label class="fm-label" for="ev-start-{{ $event->id }}">Początek</label>
                                                    <input id="ev-start-{{ $event->id }}" type="datetime-local" name="starts_at" value="{{ $event->starts_at->format('Y-m-d\TH:i') }}" required class="fm-input">
                                                </div>
                                                <div>
                                                    <label class="fm-label" for="ev-end-{{ $event->id }}">Koniec</label>
                                                    <input id="ev-end-{{ $event->id }}" type="datetime-local" name="ends_at" value="{{ $event->ends_at?->format('Y-m-d\TH:i') }}" class="fm-input">
                                                </div>
                                                <div>
                                                    <label class="fm-label" for="ev-loc-{{ $event->id }}">Miejsce</label>
                                                    <input id="ev-loc-{{ $event->id }}" type="text" name="location" value="{{ $event->location }}" maxlength="255" class="fm-input">
                                                </div>
                                                <div>
                                                    <label class="fm-label" for="ev-desc-{{ $event->id }}">Opis</label>
                                                    <textarea id="ev-desc-{{ $event->id }}" name="description" rows="2" maxlength="2000" class="fm-input">{{ $event->description }}</textarea>
                                                </div>
                                                <button type="submit" class="fm-btn-primary w-full">Zapisz</button>
                                            </form>
                                        </details>
                                        <form action="{{ route('events.destroy', $event) }}" method="POST" onsubmit="return confirm('Usunąć to wydarzenie?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="fm-btn-danger">Usuń</button>
                                        </form>
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </aside>
    </div>
@endsection
