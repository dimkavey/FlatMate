@extends('layouts.flat')

@php
    $isAdmin = (bool) Auth::user()?->is_admin;
@endphp

@section('title', 'Ogłoszenia')
@section('heading')
    Ogłoszenia <span class="text-indigo-400">mieszkania</span>
@endsection
@section('subheading', 'Ważne informacje dla wszystkich: zasady, przypomnienia, sprawy do ustalenia.')

@section('content')
    <div class="grid gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        {{-- Lista ogłoszeń --}}
        <section aria-labelledby="announcements-heading" class="space-y-4">
            <h2 id="announcements-heading" class="sr-only">Lista ogłoszeń</h2>

            @forelse($announcements as $announcement)
                @php
                    $isAuthor = (int) $announcement->user_id === (int) Auth::id();
                    $canDelete = $isAuthor || $isAdmin;
                    $wasEdited = $announcement->updated_at->gt($announcement->created_at->addMinute());
                @endphp
                <article class="fm-card p-6 {{ $announcement->is_pinned ? '!border-amber-500/40 ring-1 ring-amber-500/20' : '' }}">
                    <header class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            @if($announcement->is_pinned)
                                <span class="fm-badge mb-2 border-amber-500/40 bg-amber-500/15 text-amber-300">📌 Przypięte</span>
                            @endif
                            <h3 class="text-lg font-bold text-white">{{ $announcement->title }}</h3>
                            <p class="mt-1 text-xs text-slate-400">
                                {{ $announcement->user?->name ?? 'Były mieszkaniec' }}
                                · <time datetime="{{ $announcement->created_at->toIso8601String() }}">{{ $announcement->created_at->locale('pl')->isoFormat('D MMMM YYYY, HH:mm') }}</time>
                                @if($wasEdited)
                                    · <span class="italic">edytowano</span>
                                @endif
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-1.5">
                            @if($isAdmin)
                                <form action="{{ route('announcements.pin', $announcement) }}" method="POST">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="fm-btn-ghost">{{ $announcement->is_pinned ? 'Odepnij' : 'Przypnij' }}</button>
                                </form>
                            @endif
                            @if($isAuthor)
                                <details class="relative">
                                    <summary class="fm-btn-ghost cursor-pointer list-none">Edytuj</summary>
                                    <form action="{{ route('announcements.update', $announcement) }}" method="POST" class="absolute right-0 z-20 mt-2 w-80 space-y-3 rounded-xl border border-slate-700 bg-[#0f1523] p-4 shadow-2xl shadow-black/60">
                                        @csrf
                                        @method('PATCH')
                                        <div>
                                            <label class="fm-label" for="ann-title-{{ $announcement->id }}">Tytuł</label>
                                            <input id="ann-title-{{ $announcement->id }}" type="text" name="title" value="{{ $announcement->title }}" required maxlength="255" class="fm-input">
                                        </div>
                                        <div>
                                            <label class="fm-label" for="ann-body-{{ $announcement->id }}">Treść</label>
                                            <textarea id="ann-body-{{ $announcement->id }}" name="body" rows="5" required maxlength="5000" class="fm-input">{{ $announcement->body }}</textarea>
                                        </div>
                                        <button type="submit" class="fm-btn-primary w-full">Zapisz zmiany</button>
                                    </form>
                                </details>
                            @endif
                            @if($canDelete)
                                <form action="{{ route('announcements.destroy', $announcement) }}" method="POST" onsubmit="return confirm('Usunąć to ogłoszenie?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="fm-btn-danger">Usuń</button>
                                </form>
                            @endif
                        </div>
                    </header>

                    <p class="mt-4 whitespace-pre-line text-sm leading-relaxed text-slate-200">{{ $announcement->body }}</p>
                </article>
            @empty
                <div class="fm-card flex flex-col items-center p-10 text-center">
                    <span class="text-4xl" aria-hidden="true">📣</span>
                    <p class="mt-3 font-semibold text-white">Brak ogłoszeń</p>
                    <p class="mt-1 text-sm text-slate-400">Napisz pierwsze ogłoszenie — np. o zasadach korzystania z pralki.</p>
                </div>
            @endforelse

            @if($announcements->hasPages())
                <div class="flex items-center justify-between gap-3 text-sm">
                    @if($announcements->onFirstPage())
                        <span class="fm-btn-ghost opacity-40">← Nowsze</span>
                    @else
                        <a href="{{ $announcements->previousPageUrl() }}" class="fm-btn-ghost">← Nowsze</a>
                    @endif
                    <span class="text-xs text-slate-400">Strona {{ $announcements->currentPage() }} z {{ $announcements->lastPage() }}</span>
                    @if($announcements->hasMorePages())
                        <a href="{{ $announcements->nextPageUrl() }}" class="fm-btn-ghost">Starsze →</a>
                    @else
                        <span class="fm-btn-ghost opacity-40">Starsze →</span>
                    @endif
                </div>
            @endif
        </section>

        {{-- Formularz nowego ogłoszenia --}}
        <aside>
            <section class="fm-card sticky top-6 p-6" aria-labelledby="new-announcement-heading">
                <h2 id="new-announcement-heading" class="text-sm font-bold uppercase tracking-wider text-white">Nowe ogłoszenie</h2>
                <p class="mt-1 text-xs text-slate-400">Zobaczą je wszyscy mieszkańcy. Edytować możesz tylko swoje ogłoszenia.</p>
                <form action="{{ route('announcements.store') }}" method="POST" class="mt-4 space-y-4">
                    @csrf
                    <div>
                        <label for="ann-title" class="fm-label">Tytuł</label>
                        <input id="ann-title" type="text" name="title" value="{{ old('title') }}" required maxlength="255" placeholder="np. Przegląd kominiarski w piątek" class="fm-input">
                    </div>
                    <div>
                        <label for="ann-body" class="fm-label">Treść</label>
                        <textarea id="ann-body" name="body" rows="6" required maxlength="5000" placeholder="Szczegóły ogłoszenia..." class="fm-input">{{ old('body') }}</textarea>
                    </div>
                    @if($isAdmin)
                        <label class="flex items-center gap-2.5 text-sm text-slate-300">
                            <input type="checkbox" name="is_pinned" value="1" class="h-4 w-4 rounded border-slate-600 bg-slate-900 text-indigo-600 focus:ring-indigo-500">
                            Przypnij na górze listy
                        </label>
                    @endif
                    <button type="submit" class="fm-btn-primary w-full">Opublikuj</button>
                </form>
            </section>
        </aside>
    </div>
@endsection
