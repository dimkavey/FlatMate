{{-- Jeden wiersz zadania: wykonanie (WF-09) + edycja/usuwanie dla administratora (WF-10) --}}
@php
    $isDone = $task->isDone();
    $isMine = (int) $task->assigned_to === (int) Auth::id();
    $canExecute = $isAdmin || $task->assigned_to === null || $isMine;
    $assigneeStillMember = $task->assigned_to === null || $members->contains('id', $task->assigned_to);
@endphp
<li class="rounded-xl border {{ $isDone ? 'border-slate-800/70 bg-slate-950/30' : ($task->isOverdue() ? 'border-rose-500/30 bg-rose-950/20' : 'border-slate-800 bg-slate-950/50') }} p-3.5">
    <div class="flex flex-wrap items-start gap-3">
        @if($canExecute)
            <form action="{{ route($isDone ? 'tasks.reopen' : 'tasks.complete', $task) }}" method="POST">
                @csrf
                @method('PATCH')
                <button
                    type="submit"
                    aria-label="{{ $isDone ? 'Przywróć zadanie: ' : 'Oznacz jako wykonane: ' }}{{ $task->title }}"
                    title="{{ $isDone ? 'Przywróć do wykonania' : 'Oznacz jako wykonane' }}"
                    class="mt-0.5 flex h-6 w-6 items-center justify-center rounded-lg border-2 transition {{ $isDone ? 'border-emerald-500 bg-emerald-500 text-white hover:bg-emerald-400' : 'border-slate-600 hover:border-emerald-400 hover:bg-emerald-500/10' }}"
                >
                    @if($isDone)
                        <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 010 1.4l-8 8a1 1 0 01-1.4 0l-4-4a1 1 0 111.4-1.4L8 12.58l7.3-7.3a1 1 0 011.4 0z" clip-rule="evenodd"/></svg>
                    @endif
                </button>
            </form>
        @else
            <span class="mt-0.5 h-6 w-6 rounded-lg border-2 {{ $isDone ? 'border-emerald-500 bg-emerald-500' : 'border-slate-700' }}" aria-hidden="true"></span>
        @endif

        <div class="min-w-0 flex-1">
            <p class="text-sm font-semibold {{ $isDone ? 'text-slate-500 line-through' : 'text-white' }}">{{ $task->title }}</p>
            @if($task->description)
                <p class="mt-0.5 text-xs text-slate-400">{{ $task->description }}</p>
            @endif
            <div class="mt-2 flex flex-wrap items-center gap-1.5">
                @if($task->assignee)
                    <span class="fm-badge {{ $isMine ? 'border-indigo-500/40 bg-indigo-500/15 text-indigo-200' : 'border-slate-700 bg-slate-800/70 text-slate-300' }}">
                        {{ $isMine ? 'Ty' : $task->assignee->name }}{{ $assigneeStillMember ? '' : ' (były mieszkaniec)' }}
                    </span>
                @else
                    <span class="fm-badge border-amber-500/30 bg-amber-500/10 text-amber-300">Ktokolwiek</span>
                @endif
                @if($showDate ?? false)
                    <span class="fm-badge border-rose-500/30 bg-rose-500/10 text-rose-300">
                        termin {{ $task->due_date->locale('pl')->isoFormat('D MMM') }}
                    </span>
                @endif
                @if($task->template)
                    <span class="fm-badge border-slate-700 bg-slate-900 text-slate-400" title="Z szablonu">↻ {{ $task->template->recurrenceLabel() }}</span>
                @endif
                @if($isDone && $task->completer)
                    <span class="text-xs text-emerald-400/80">
                        ✓ {{ $task->completer->name }}, {{ $task->completed_at?->locale('pl')->isoFormat('D MMM, HH:mm') }}
                    </span>
                @endif
            </div>
        </div>

        @if($isAdmin)
            <div class="flex items-center gap-1.5">
                <details class="group relative">
                    <summary class="fm-btn-ghost cursor-pointer list-none">Edytuj</summary>
                    <form action="{{ route('tasks.update', $task) }}" method="POST" class="absolute right-0 z-20 mt-2 w-72 space-y-3 rounded-xl border border-slate-700 bg-[#0f1523] p-4 shadow-2xl shadow-black/60">
                        @csrf
                        @method('PATCH')
                        <div>
                            <label class="fm-label" for="task-title-{{ $task->id }}">Tytuł</label>
                            <input id="task-title-{{ $task->id }}" type="text" name="title" value="{{ $task->title }}" required maxlength="255" class="fm-input">
                        </div>
                        <div>
                            <label class="fm-label" for="task-desc-{{ $task->id }}">Opis</label>
                            <input id="task-desc-{{ $task->id }}" type="text" name="description" value="{{ $task->description }}" maxlength="2000" class="fm-input">
                        </div>
                        <div>
                            <label class="fm-label" for="task-date-{{ $task->id }}">Termin</label>
                            <input id="task-date-{{ $task->id }}" type="date" name="due_date" value="{{ $task->due_date->toDateString() }}" required class="fm-input">
                        </div>
                        <div>
                            <label class="fm-label" for="task-assignee-{{ $task->id }}">Osoba</label>
                            <select id="task-assignee-{{ $task->id }}" name="assigned_to" class="fm-input">
                                <option value="">Ktokolwiek</option>
                                @foreach($members as $member)
                                    <option value="{{ $member->id }}" @selected((int) $task->assigned_to === (int) $member->id)>{{ $member->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" class="fm-btn-primary w-full">Zapisz</button>
                    </form>
                </details>
                <form action="{{ route('tasks.destroy', $task) }}" method="POST" onsubmit="return confirm('Usunąć to zadanie?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="fm-btn-danger" aria-label="Usuń zadanie {{ $task->title }}">Usuń</button>
                </form>
            </div>
        @endif
    </div>
</li>
