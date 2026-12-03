<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithFlat;
use App\Models\Event;
use App\Models\Flat;
use App\Models\FlatBill;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * WF-12 Wspólny kalendarz wydarzeń. Pokazuje wydarzenia mieszkańców oraz — dla kontekstu —
 * terminy zadań z harmonogramu i terminy płatności rachunków.
 */
class EventController extends Controller
{
    use InteractsWithFlat;

    public function index(Request $request)
    {
        $user = $this->flatMember($request);

        // BŁ-09: tylko poprawny miesiąc RRRR-MM (01–12); inaczej bieżący miesiąc (bez „przepełnienia” 2026-13 → 2027-01)
        $monthParam = (string) $request->query('month', '');
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthParam)
            ? CarbonImmutable::createFromFormat('!Y-m', $monthParam)
            : CarbonImmutable::today()->startOfMonth();
        $month = $month->startOfMonth();

        // Siatka kalendarza: pełne tygodnie od poniedziałku do niedzieli
        $gridStart = $month->startOfWeek();
        $gridEnd = $month->endOfMonth()->endOfWeek();

        $events = Event::with('user')
            ->where('flat_id', $user->flat_id)
            ->where('starts_at', '<=', $gridEnd->endOfDay())
            ->where(function ($q) use ($gridStart) {
                $q->where('starts_at', '>=', $gridStart)
                    ->orWhere('ends_at', '>=', $gridStart);
            })
            ->orderBy('starts_at')
            ->get();

        $tasks = Task::with('assignee')
            ->where('flat_id', $user->flat_id)
            ->whereDate('due_date', '>=', $gridStart->toDateString())
            ->whereDate('due_date', '<=', $gridEnd->toDateString())
            ->orderBy('due_date')
            ->get();

        $bills = FlatBill::where('flat_id', $user->flat_id)
            ->whereDate('due_date', '>=', $gridStart->toDateString())
            ->whereDate('due_date', '<=', $gridEnd->toDateString())
            ->get();

        // Pozycje pogrupowane po dniu (wydarzenie wielodniowe pojawia się w każdym swoim dniu)
        $itemsByDay = [];
        foreach ($events as $event) {
            $from = CarbonImmutable::parse($event->starts_at)->startOfDay()->max($gridStart);
            $to = CarbonImmutable::parse($event->ends_at ?? $event->starts_at)->startOfDay()->min($gridEnd->startOfDay());
            for ($day = $from; $day->lte($to); $day = $day->addDay()) {
                $itemsByDay[$day->toDateString()]['events'][] = $event;
            }
        }
        foreach ($tasks as $task) {
            $itemsByDay[$task->due_date->toDateString()]['tasks'][] = $task;
        }
        foreach ($bills as $bill) {
            $itemsByDay[$bill->due_date->toDateString()]['bills'][] = $bill;
        }

        $weeks = [];
        for ($day = $gridStart; $day->lte($gridEnd); $day = $day->addDay()) {
            $weeks[intdiv($gridStart->diffInDays($day), 7)][] = $day;
        }

        $upcomingEvents = Event::with('user')
            ->where('flat_id', $user->flat_id)
            ->where(function ($q) {
                $q->where('starts_at', '>=', now()->startOfDay())
                    ->orWhere('ends_at', '>=', now());
            })
            ->orderBy('starts_at')
            ->take(6)
            ->get();

        return view('calendar.index', [
            'flat' => Flat::find($user->flat_id),
            'month' => $month,
            'weeks' => $weeks,
            'itemsByDay' => $itemsByDay,
            'upcomingEvents' => $upcomingEvents,
        ]);
    }

    public function store(Request $request)
    {
        $user = $this->flatMember($request);

        Event::create($this->validateEvent($request) + [
            'flat_id' => $user->flat_id,
            'user_id' => $user->id,
        ]);

        return redirect()->back()->with('success', 'Dodano wydarzenie do wspólnego kalendarza.');
    }

    public function update(Request $request, Event $event)
    {
        $user = $this->flatMember($request);
        $this->ensureSameFlat($user, $event->flat_id);

        if (!$this->isAuthorOrAdmin($user, $event->user_id)) {
            abort(403, 'Wydarzenie może edytować tylko autor lub administrator mieszkania.');
        }

        $event->update($this->validateEvent($request));

        return redirect()->back()->with('success', 'Zaktualizowano wydarzenie.');
    }

    public function destroy(Request $request, Event $event)
    {
        $user = $this->flatMember($request);
        $this->ensureSameFlat($user, $event->flat_id);

        if (!$this->isAuthorOrAdmin($user, $event->user_id)) {
            abort(403, 'Wydarzenie może usunąć tylko autor lub administrator mieszkania.');
        }

        $event->delete();

        return redirect()->back()->with('success', 'Usunięto wydarzenie.');
    }

    private function validateEvent(Request $request): array
    {
        return $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'location' => 'nullable|string|max:255',
            'starts_at' => 'required|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
        ], [
            'ends_at.after_or_equal' => 'Koniec wydarzenia nie może być wcześniej niż jego początek.',
        ]);
    }
}
