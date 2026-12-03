<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\InteractsWithFlat;
use App\Models\TaskTemplate;
use App\Services\TaskScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * WF-10 Szablony zadań — tworzy, edytuje i usuwa wyłącznie administrator mieszkania.
 */
class TaskTemplateController extends Controller
{
    use InteractsWithFlat;

    public function store(Request $request)
    {
        $user = $this->flatAdmin($request, 'Tylko administrator mieszkania może tworzyć szablony zadań.');

        TaskTemplate::create($this->validateTemplate($request, $user->flat_id) + [
            'flat_id' => $user->flat_id,
            'created_by' => $user->id,
        ]);

        return redirect()->back()->with('success', 'Utworzono szablon zadania. Teraz możesz wygenerować z niego harmonogram.');
    }

    public function update(Request $request, TaskTemplate $template)
    {
        $user = $this->flatAdmin($request, 'Tylko administrator mieszkania może edytować szablony zadań.');
        $this->ensureSameFlat($user, $template->flat_id);

        $template->update($this->validateTemplate($request, $user->flat_id));

        return redirect()->back()->with('success', 'Zaktualizowano szablon. Zmiany dotyczą nowo generowanych zadań.');
    }

    public function destroy(Request $request, TaskTemplate $template)
    {
        $user = $this->flatAdmin($request, 'Tylko administrator mieszkania może usuwać szablony zadań.');
        $this->ensureSameFlat($user, $template->flat_id);

        // Wykonane zadania zostają w historii; usuwamy tylko przyszłe, niewykonane
        $template->tasks()
            ->where('status', 'todo')
            ->whereDate('due_date', '>=', today()->toDateString())
            ->delete();
        $template->delete();

        return redirect()->back()->with('success', 'Usunięto szablon wraz z jego nadchodzącymi zadaniami.');
    }

    public function generate(Request $request, TaskTemplate $template, TaskScheduler $scheduler)
    {
        $user = $this->flatAdmin($request, 'Tylko administrator mieszkania może planować zadania.');
        $this->ensureSameFlat($user, $template->flat_id);

        $validated = $request->validate([
            'start_date' => 'required|date',
            'occurrences' => 'required|integer|min:1|max:' . TaskScheduler::MAX_OCCURRENCES,
        ]);

        $created = $scheduler->generate(
            $template,
            CarbonImmutable::parse($validated['start_date'])->startOfDay(),
            (int) $validated['occurrences'],
            $user->id,
        );

        $message = $created > 0
            ? "Dodano {$created} zadań do harmonogramu."
            : 'Nie dodano nowych zadań — w tych terminach harmonogram już je zawiera.';

        return redirect()->back()->with('success', $message);
    }

    private function validateTemplate(Request $request, int $flatId): array
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'recurrence' => ['required', Rule::in(array_keys(TaskTemplate::RECURRENCE_LABELS))],
            'rotate_assignees' => 'nullable|boolean',
            'default_assignee_id' => [
                'nullable',
                Rule::exists('users', 'id')->where('flat_id', $flatId),
            ],
        ], [
            'default_assignee_id.exists' => 'Wybrana osoba nie należy do tego mieszkania.',
        ]);

        $validated['rotate_assignees'] = $request->boolean('rotate_assignees');

        return $validated;
    }
}
