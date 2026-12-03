<?php

namespace App\Services;

use App\Models\Task;
use App\Models\TaskTemplate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Generuje zadania w harmonogramie na podstawie szablonu (WF-09 / WF-10),
 * z opcjonalną rotacją osoby odpowiedzialnej między mieszkańcami.
 */
class TaskScheduler
{
    /** Maksymalna liczba wystąpień generowanych jednym kliknięciem. */
    public const MAX_OCCURRENCES = 26;

    /**
     * @return int liczba nowo utworzonych zadań
     */
    public function generate(TaskTemplate $template, CarbonImmutable $startDate, int $occurrences, ?int $createdBy = null): int
    {
        $occurrences = max(1, min($occurrences, self::MAX_OCCURRENCES));
        $members = $this->members($template->flat_id);
        $nextIndex = $this->nextRotationIndex($template, $members);
        $created = 0;

        foreach ($this->dates($template->recurrence, $startDate, $occurrences) as $date) {
            $exists = Task::where('task_template_id', $template->id)
                ->whereDate('due_date', $date->toDateString())
                ->exists();

            if ($exists) {
                continue;
            }

            $assigneeId = null;
            if ($template->rotate_assignees && $members->isNotEmpty()) {
                $assigneeId = $members[$nextIndex % $members->count()]->id;
                $nextIndex++;
            } elseif ($template->default_assignee_id && $members->contains('id', $template->default_assignee_id)) {
                $assigneeId = $template->default_assignee_id;
            }

            Task::create([
                'flat_id' => $template->flat_id,
                'task_template_id' => $template->id,
                'created_by' => $createdBy,
                'assigned_to' => $assigneeId,
                'title' => $template->title,
                'description' => $template->description,
                'due_date' => $date->toDateString(),
                'status' => Task::STATUS_TODO,
            ]);
            $created++;
        }

        return $created;
    }

    /**
     * @return list<CarbonImmutable>
     */
    public function dates(string $recurrence, CarbonImmutable $startDate, int $occurrences): array
    {
        if ($recurrence === TaskTemplate::RECURRENCE_NONE) {
            return [$startDate];
        }

        $dates = [];
        for ($i = 0; $i < $occurrences; $i++) {
            $dates[] = match ($recurrence) {
                TaskTemplate::RECURRENCE_DAILY => $startDate->addDays($i),
                TaskTemplate::RECURRENCE_MONTHLY => $startDate->addMonthsNoOverflow($i),
                default => $startDate->addWeeks($i),
            };
        }

        return $dates;
    }

    /** Mieszkańcy w stałej kolejności (po id), aby rotacja była przewidywalna. */
    private function members(int $flatId): Collection
    {
        return User::where('flat_id', $flatId)->orderBy('id')->get()->values();
    }

    /** Rotacja kontynuuje od osoby po tej, która miała ostatnie wygenerowane zadanie. */
    private function nextRotationIndex(TaskTemplate $template, Collection $members): int
    {
        if ($members->isEmpty()) {
            return 0;
        }

        $lastAssigneeId = Task::where('task_template_id', $template->id)
            ->whereNotNull('assigned_to')
            ->orderByDesc('due_date')
            ->value('assigned_to');

        if ($lastAssigneeId === null) {
            $defaultIndex = $members->search(fn (User $m) => (int) $m->id === (int) $template->default_assignee_id);
            return $defaultIndex === false ? 0 : $defaultIndex;
        }

        $lastIndex = $members->search(fn (User $m) => (int) $m->id === (int) $lastAssigneeId);

        return $lastIndex === false ? 0 : $lastIndex + 1;
    }
}
