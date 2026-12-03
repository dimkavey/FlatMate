@extends('layouts.flat')

@php
    $isAdmin = (bool) Auth::user()?->is_admin;
    $today = \Carbon\CarbonImmutable::today();
    $weekQuery = fn ($date) => array_filter(['week' => $date->toDateString(), 'mine' => $onlyMine ? 1 : null]);
@endphp

@section('title', 'Harmonogram zadań')
@section('heading')
    Harmonogram <span class="text-indigo-400">zadań</span>
@endsection
@section('subheading', 'Kto, co i kiedy robi w mieszkaniu. Odhacz zadanie, gdy je wykonasz.')

@section('header-actions')
    <div class="rounded-xl border border-slate-800 bg-[#111827]/90 px-4 py-3 text-sm">
        <span class="text-slate-400">Twoje otwarte zadania:</span>
        <span class="ml-1.5 font-semibold {{ $myOpenCount > 0 ? 'text-amber-300' : 'text-emerald-300' }}">{{ $myOpenCount }}</span>
    </div>
    <a
        href="{{ route('tasks.index', array_filter(['week' => $weekStart->toDateString(), 'mine' => $onlyMine ? null : 1])) }}"
        class="rounded-xl border px-4 py-3 text-sm font-semibold transition {{ $onlyMine ? 'border-indigo-500/60 bg-indigo-600 text-white' : 'border-slate-800 bg-[#111827]/90 text-slate-300 hover:text-white' }}"
    >
        {{ $onlyMine ? 'Pokaż wszystkie' : 'Tylko moje' }}
    </a>
@endsection

@section('content')
    {{-- Zaległe zadania --}}
    @if($overdueTasks->isNotEmpty())
        <section class="rounded-2xl border border-rose-500/30 bg-rose-950/20 p-5" aria-labelledby="overdue-heading">
            <h2 id="overdue-heading" class="flex items-center gap-2 text-base font-bold text-rose-200">
                Zaległe zadania
                <span class="fm-badge border-rose-500/40 bg-rose-500/15 text-rose-200">{{ $overdueTasks->count() }}</span>
            </h2>
            <ul class="mt-4 space-y-2.5">
                @foreach($overdueTasks as $task)
                    @include('tasks._task-row', ['task' => $task, 'showDate' => true])
                @endforeach
            </ul>
        </section>
    @endif

    {{-- Harmonogram tygodnia --}}
    <section class="fm-card p-6" aria-labelledby="week-heading">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 id="week-heading" class="text-lg font-bold text-white">
                    {{ $weekStart->locale('pl')->isoFormat('D MMMM') }} – {{ $weekEnd->locale('pl')->isoFormat('D MMMM YYYY') }}
                </h2>
                <p class="mt-0.5 text-xs text-slate-400">
                    {{ $onlyMine ? 'Widzisz tylko zadania przypisane do Ciebie.' : 'Widzisz zadania wszystkich mieszkańców.' }}
                </p>
            </div>
            <div class="flex items-center gap-1.5">
                <a href="{{ route('tasks.index', $weekQuery($weekStart->subWeek())) }}" class="fm-btn-ghost" aria-label="Poprzedni tydzień">← Poprzedni</a>
                <a href="{{ route('tasks.index', $weekQuery($today)) }}" class="fm-btn-ghost">Dziś</a>
                <a href="{{ route('tasks.index', $weekQuery($weekStart->addWeek())) }}" class="fm-btn-ghost" aria-label="Następny tydzień">Następny →</a>
            </div>
        </div>

        <div class="mt-6 space-y-2.5">
            @foreach($days as $day)
                @php
                    $dayTasks = $weekTasks->get($day->toDateString(), collect());
                    $isToday = $day->isSameDay($today);
                @endphp
                <div class="flex flex-col gap-3 rounded-xl border {{ $isToday ? 'border-indigo-500/50 bg-indigo-950/20' : 'border-slate-800 bg-slate-950/30' }} p-3 sm:flex-row">
                    <div class="flex shrink-0 items-baseline gap-2 sm:w-32 sm:flex-col sm:gap-0">
                        <span class="text-xs font-bold uppercase tracking-wider {{ $isToday ? 'text-indigo-300' : 'text-slate-400' }}">{{ $day->locale('pl')->isoFormat('dddd') }}</span>
                        <span class="text-2xl font-extrabold {{ $isToday ? 'text-white' : 'text-slate-200' }}">{{ $day->day }}<span class="ml-1 text-xs font-medium text-slate-500">{{ $day->locale('pl')->isoFormat('MMM') }}</span></span>
                        @if($isToday)<span class="fm-badge mt-1 w-fit border-indigo-500/40 bg-indigo-500/15 text-indigo-200">dziś</span>@endif
                    </div>
                    @if($dayTasks->isEmpty())
                        <p class="self-center text-xs text-slate-600">Brak zadań</p>
                    @else
                        <ul class="flex-1 space-y-2">
                            @foreach($dayTasks as $task)
                                @include('tasks._task-row', ['task' => $task])
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endforeach
        </div>
    </section>

    @if($isAdmin)
        <div class="grid gap-6 lg:grid-cols-2">
            {{-- WF-10: nowe zadanie jednorazowe --}}
            <section class="fm-card p-6" aria-labelledby="new-task-heading">
                <h2 id="new-task-heading" class="text-sm font-bold uppercase tracking-wider text-white">Dodaj zadanie</h2>
                <p class="mt-1 text-xs text-slate-400">Pojedyncze zadanie z terminem — np. „Odebrać paczkę dla mieszkania”.</p>
                <form action="{{ route('tasks.store') }}" method="POST" class="mt-4 grid gap-4 sm:grid-cols-2">
                    @csrf
                    <div class="sm:col-span-2">
                        <label for="new-task-title" class="fm-label">Tytuł</label>
                        <input id="new-task-title" type="text" name="title" value="{{ old('title') }}" required maxlength="255" placeholder="np. Umyć lodówkę" class="fm-input">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="new-task-desc" class="fm-label">Opis (opcjonalnie)</label>
                        <input id="new-task-desc" type="text" name="description" value="{{ old('description') }}" maxlength="2000" class="fm-input">
                    </div>
                    <div>
                        <label for="new-task-date" class="fm-label">Termin</label>
                        <input id="new-task-date" type="date" name="due_date" value="{{ old('due_date', $today->toDateString()) }}" required class="fm-input">
                    </div>
                    <div>
                        <label for="new-task-assignee" class="fm-label">Osoba</label>
                        <select id="new-task-assignee" name="assigned_to" class="fm-input">
                            <option value="">Ktokolwiek</option>
                            @foreach($members as $member)
                                <option value="{{ $member->id }}" @selected(old('assigned_to') == $member->id)>{{ $member->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <button type="submit" class="fm-btn-primary w-full">Dodaj do harmonogramu</button>
                    </div>
                </form>
            </section>

            {{-- WF-10: nowy szablon --}}
            <section class="fm-card p-6" aria-labelledby="new-template-heading">
                <h2 id="new-template-heading" class="text-sm font-bold uppercase tracking-wider text-white">Nowy szablon zadania</h2>
                <p class="mt-1 text-xs text-slate-400">Zadanie powtarzalne, np. „Wynieść śmieci” co tydzień z rotacją między mieszkańcami.</p>
                <form action="{{ route('task-templates.store') }}" method="POST" class="mt-4 grid gap-4 sm:grid-cols-2">
                    @csrf
                    <div class="sm:col-span-2">
                        <label for="tpl-title" class="fm-label">Nazwa</label>
                        <input id="tpl-title" type="text" name="title" required maxlength="255" placeholder="np. Wynieść śmieci" class="fm-input">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="tpl-desc" class="fm-label">Opis (opcjonalnie)</label>
                        <input id="tpl-desc" type="text" name="description" maxlength="2000" class="fm-input">
                    </div>
                    <div>
                        <label for="tpl-recurrence" class="fm-label">Powtarzanie</label>
                        <select id="tpl-recurrence" name="recurrence" class="fm-input">
                            @foreach($recurrenceLabels as $value => $label)
                                <option value="{{ $value }}" @selected($value === 'weekly')>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="tpl-assignee" class="fm-label">Pierwsza / stała osoba</label>
                        <select id="tpl-assignee" name="default_assignee_id" class="fm-input">
                            <option value="">— brak —</option>
                            @foreach($members as $member)
                                <option value="{{ $member->id }}">{{ $member->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <label class="flex items-center gap-2.5 text-sm text-slate-300 sm:col-span-2">
                        <input type="checkbox" name="rotate_assignees" value="1" checked class="h-4 w-4 rounded border-slate-600 bg-slate-900 text-indigo-600 focus:ring-indigo-500">
                        Rotacja: kolejne terminy przypadają kolejnym mieszkańcom
                    </label>
                    <div class="sm:col-span-2">
                        <button type="submit" class="fm-btn-primary w-full">Utwórz szablon</button>
                    </div>
                </form>
            </section>
        </div>
    @endif

    {{-- Szablony zadań --}}
    <section class="fm-card p-6" aria-labelledby="templates-heading">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="templates-heading" class="text-lg font-bold text-white">Szablony zadań</h2>
            @unless($isAdmin)
                <span class="rounded-full border border-slate-700 bg-slate-800/80 px-3 py-1 text-xs font-medium text-slate-400">Szablonami zarządza administrator</span>
            @endunless
        </div>

        @if($templates->isEmpty())
            <p class="mt-4 text-sm text-slate-400">Nie ma jeszcze szablonów.{{ $isAdmin ? ' Utwórz pierwszy powyżej.' : '' }}</p>
        @else
            <ul class="mt-4 divide-y divide-slate-800">
                @foreach($templates as $template)
                    <li class="flex flex-wrap items-center justify-between gap-4 py-4">
                        <div class="min-w-0">
                            <p class="font-semibold text-white">{{ $template->title }}</p>
                            <div class="mt-1 flex flex-wrap gap-1.5 text-xs">
                                <span class="fm-badge border-indigo-500/30 bg-indigo-500/10 text-indigo-300">{{ $template->recurrenceLabel() }}</span>
                                @if($template->rotate_assignees)
                                    <span class="fm-badge border-emerald-500/30 bg-emerald-500/10 text-emerald-300">Rotacja</span>
                                @elseif($template->defaultAssignee)
                                    <span class="fm-badge border-slate-700 bg-slate-800/70 text-slate-300">{{ $template->defaultAssignee->name }}</span>
                                @endif
                                @if($template->description)
                                    <span class="text-slate-400">{{ $template->description }}</span>
                                @endif
                            </div>
                        </div>

                        @if($isAdmin)
                            <div class="flex flex-wrap items-end gap-2">
                                <form action="{{ route('task-templates.generate', $template) }}" method="POST" class="flex flex-wrap items-end gap-2">
                                    @csrf
                                    <div>
                                        <label class="fm-label text-[10px]" for="gen-start-{{ $template->id }}">Od</label>
                                        <input id="gen-start-{{ $template->id }}" type="date" name="start_date" value="{{ $today->toDateString() }}" required class="fm-input !mt-1 !py-1.5">
                                    </div>
                                    @if($template->recurrence !== 'none')
                                        <div>
                                            <label class="fm-label text-[10px]" for="gen-count-{{ $template->id }}">Ile razy</label>
                                            <input id="gen-count-{{ $template->id }}" type="number" name="occurrences" value="4" min="1" max="{{ \App\Services\TaskScheduler::MAX_OCCURRENCES }}" required class="fm-input !mt-1 w-20 !py-1.5">
                                        </div>
                                    @else
                                        <input type="hidden" name="occurrences" value="1">
                                    @endif
                                    <button type="submit" class="fm-btn-success !py-2">Zaplanuj</button>
                                </form>

                                <details class="relative">
                                    <summary class="fm-btn-ghost cursor-pointer list-none !py-2">Edytuj</summary>
                                    <form action="{{ route('task-templates.update', $template) }}" method="POST" class="absolute right-0 z-20 mt-2 w-72 space-y-3 rounded-xl border border-slate-700 bg-[#0f1523] p-4 shadow-2xl shadow-black/60">
                                        @csrf
                                        @method('PATCH')
                                        <div>
                                            <label class="fm-label" for="tpl-title-{{ $template->id }}">Nazwa</label>
                                            <input id="tpl-title-{{ $template->id }}" type="text" name="title" value="{{ $template->title }}" required maxlength="255" class="fm-input">
                                        </div>
                                        <div>
                                            <label class="fm-label" for="tpl-desc-{{ $template->id }}">Opis</label>
                                            <input id="tpl-desc-{{ $template->id }}" type="text" name="description" value="{{ $template->description }}" maxlength="2000" class="fm-input">
                                        </div>
                                        <div>
                                            <label class="fm-label" for="tpl-rec-{{ $template->id }}">Powtarzanie</label>
                                            <select id="tpl-rec-{{ $template->id }}" name="recurrence" class="fm-input">
                                                @foreach($recurrenceLabels as $value => $label)
                                                    <option value="{{ $value }}" @selected($template->recurrence === $value)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div>
                                            <label class="fm-label" for="tpl-asg-{{ $template->id }}">Pierwsza / stała osoba</label>
                                            <select id="tpl-asg-{{ $template->id }}" name="default_assignee_id" class="fm-input">
                                                <option value="">— brak —</option>
                                                @foreach($members as $member)
                                                    <option value="{{ $member->id }}" @selected((int) $template->default_assignee_id === (int) $member->id)>{{ $member->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <label class="flex items-center gap-2 text-sm text-slate-300">
                                            <input type="checkbox" name="rotate_assignees" value="1" @checked($template->rotate_assignees) class="h-4 w-4 rounded border-slate-600 bg-slate-900 text-indigo-600">
                                            Rotacja między mieszkańcami
                                        </label>
                                        <button type="submit" class="fm-btn-primary w-full">Zapisz szablon</button>
                                    </form>
                                </details>

                                <form action="{{ route('task-templates.destroy', $template) }}" method="POST" onsubmit="return confirm('Usunąć szablon? Nadchodzące niewykonane zadania z tego szablonu też zostaną usunięte.')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="fm-btn-danger !py-2">Usuń</button>
                                </form>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
