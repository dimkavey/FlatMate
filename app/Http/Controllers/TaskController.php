<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithFlat;
use App\Models\Flat;
use App\Models\Task;
use App\Models\TaskTemplate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * WF-09 Harmonogram i wykonanie zadań, WF-10 Tworzenie i edycja zadań (administrator).
 */
class TaskController extends Controller
{
    use InteractsWithFlat;

    public function index(Request $request)
    {
        $user = $this->flatMember($request);

        // Tydzień harmonogramu (od poniedziałku); ?week=RRRR-MM-DD przesuwa widok
        try {
            $weekStart = $request->filled('week')
                ? CarbonImmutable::parse($request->query('week'))->startOfWeek()
                : CarbonImmutable::today()->startOfWeek();
        } catch (\Throwable) {
            $weekStart = CarbonImmutable::today()->startOfWeek();
        }
        $weekEnd = $weekStart->endOfWeek();
        $onlyMine = $request->boolean('mine');

        $baseQuery = Task::with(['assignee', 'completer', 'template'])
            ->where('flat_id', $user->flat_id)
            ->when($onlyMine, fn ($q) => $q->where('assigned_to', $user->id));

        $weekTasks = (clone $baseQuery)
            ->whereDate('due_date', '>=', $weekStart->toDateString())
            ->whereDate('due_date', '<=', $weekEnd->toDateString())
            ->orderBy('due_date')
            ->orderBy('status')
            ->orderBy('title')
            ->get()
            ->groupBy(fn (Task $task) => $task->due_date->toDateString());

        // Zaległe zadania spoza wyświetlanego tygodnia (te z bieżącego tygodnia są wyróżnione w harmonogramie)
        $overdueTasks = (clone $baseQuery)
            ->where('status', Task::STATUS_TODO)
            ->whereDate('due_date', '<', CarbonImmutable::today()->toDateString())
            ->where(function ($q) use ($weekStart, $weekEnd) {
                $q->whereDate('due_date', '<', $weekStart->toDateString())
                    ->orWhereDate('due_date', '>', $weekEnd->toDateString());
            })
            ->orderBy('due_date')
            ->get();

        $days = collect(range(0, 6))->map(fn (int $i) => $weekStart->addDays($i));

        $myOpenCount = Task::where('flat_id', $user->flat_id)
            ->where('assigned_to', $user->id)
            ->where('status', Task::STATUS_TODO)
            ->count();

        $templates = TaskTemplate::with('defaultAssignee')
            ->where('flat_id', $user->flat_id)
            ->orderBy('title')
            ->get();

        return view('tasks.index', [
            'flat' => Flat::find($user->flat_id),
            'members' => User::where('flat_id', $user->flat_id)->orderBy('name')->get(),
            'weekStart' => $weekStart,
            'weekEnd' => $weekEnd,
            'days' => $days,
            'weekTasks' => $weekTasks,
            'overdueTasks' => $overdueTasks,
            'onlyMine' => $onlyMine,
            'myOpenCount' => $myOpenCount,
            'templates' => $templates,
            'recurrenceLabels' => TaskTemplate::RECURRENCE_LABELS,
        ]);
    }

    public function store(Request $request)
    {
        $user = $this->flatAdmin($request, 'Tylko administrator mieszkania może dodawać zadania.');
        $validated = $this->validateTask($request, $user->flat_id);

        Task::create($validated + [
            'flat_id' => $user->flat_id,
            'created_by' => $user->id,
            'status' => Task::STATUS_TODO,
        ]);

        return redirect()->back()->with('success', 'Dodano zadanie do harmonogramu.');
    }

    public function update(Request $request, Task $task)
    {
        $user = $this->flatAdmin($request, 'Tylko administrator mieszkania może edytować zadania.');
        $this->ensureSameFlat($user, $task->flat_id);

        $task->update($this->validateTask($request, $user->flat_id));

        return redirect()->back()->with('success', 'Zaktualizowano zadanie.');
    }

    public function destroy(Request $request, Task $task)
    {
        $user = $this->flatAdmin($request, 'Tylko administrator mieszkania może usuwać zadania.');
        $this->ensureSameFlat($user, $task->flat_id);

        $task->delete();

        return redirect()->back()->with('success', 'Usunięto zadanie.');
    }

    /** Oznaczenie zadania jako wykonanego — osoba przypisana, administrator lub ktokolwiek, gdy zadanie jest nieprzypisane. */
    public function complete(Request $request, Task $task)
    {
        $user = $this->flatMember($request);
        $this->ensureSameFlat($user, $task->flat_id);
        $this->ensureCanExecute($user, $task);

        // BŁ-01: drugie kliknięcie (np. ze starej karty) nie nadpisuje, kto i kiedy wykonał zadanie
        if ($task->isDone()) {
            $who = $task->completer?->name ?? 'inny mieszkaniec';
            return redirect()->back()->with('success', 'Zadanie „' . $task->title . '” było już wykonane (' . $who . ', '
                . $task->completed_at?->format('d.m.Y H:i') . ').');
        }

        $task->update([
            'status' => Task::STATUS_DONE,
            'completed_at' => now(),
            'completed_by' => $user->id,
        ]);

        return redirect()->back()->with('success', 'Zadanie „' . $task->title . '” oznaczono jako wykonane. Dzięki!');
    }

    public function reopen(Request $request, Task $task)
    {
        $user = $this->flatMember($request);
        $this->ensureSameFlat($user, $task->flat_id);
        $this->ensureCanExecute($user, $task);

        $task->update([
            'status' => Task::STATUS_TODO,
            'completed_at' => null,
            'completed_by' => null,
        ]);

        return redirect()->back()->with('success', 'Przywrócono zadanie do wykonania.');
    }

    private function ensureCanExecute(User $user, Task $task): void
    {
        $allowed = $user->is_admin
            || $task->assigned_to === null
            || (int) $task->assigned_to === (int) $user->id;

        if (!$allowed) {
            abort(403, 'To zadanie jest przypisane do innego mieszkańca.');
        }
    }

    private function validateTask(Request $request, int $flatId): array
    {
        return $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'due_date' => 'required|date',
            'assigned_to' => [
                'nullable',
                Rule::exists('users', 'id')->where('flat_id', $flatId),
            ],
        ], [
            'assigned_to.exists' => 'Wybrana osoba nie należy do tego mieszkania.',
        ]);
    }
}
