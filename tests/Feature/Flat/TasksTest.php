<?php

use App\Models\Flat;
use App\Models\Task;
use App\Models\TaskTemplate;
use App\Models\User;
use Carbon\CarbonImmutable;

// WF-09 Harmonogram i wykonanie zadań

test('harmonogram wyświetla zadania bieżącego tygodnia, także z ostatniego dnia tygodnia', function () {
    [$flat, $admin, $member] = flatWithMembers();
    $sunday = CarbonImmutable::today()->endOfWeek()->toDateString();

    Task::create(['flat_id' => $flat->id, 'title' => 'Odkurzyć salon', 'due_date' => $sunday, 'assigned_to' => $member->id]);

    $this->actingAs($member)->get('/tasks')
        ->assertOk()
        ->assertSee('Harmonogram')
        ->assertSee('Odkurzyć salon');
});

test('użytkownik bez mieszkania jest kierowany do konfiguracji mieszkania', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/tasks')->assertRedirect(route('flats.setup'));
});

test('osoba przypisana może oznaczyć zadanie jako wykonane i przywrócić je', function () {
    [$flat, $admin, $member] = flatWithMembers();
    $task = Task::create(['flat_id' => $flat->id, 'title' => 'Śmieci', 'due_date' => today(), 'assigned_to' => $member->id]);

    $this->actingAs($member)->patch(route('tasks.complete', $task))->assertRedirect();
    $task->refresh();
    expect($task->status)->toBe(Task::STATUS_DONE)
        ->and((int) $task->completed_by)->toBe($member->id)
        ->and($task->completed_at)->not->toBeNull();

    $this->actingAs($member)->patch(route('tasks.reopen', $task));
    expect($task->refresh()->status)->toBe(Task::STATUS_TODO);
});

test('mieszkaniec nie może wykonać zadania przypisanego komuś innemu', function () {
    [$flat, $admin, $member] = flatWithMembers();
    $task = Task::create(['flat_id' => $flat->id, 'title' => 'Zmywanie', 'due_date' => today(), 'assigned_to' => $admin->id]);

    $this->actingAs($member)->patch(route('tasks.complete', $task))->assertForbidden();
    expect($task->refresh()->status)->toBe(Task::STATUS_TODO);
});

test('nieprzypisane zadanie może wykonać każdy mieszkaniec', function () {
    [$flat, $admin, $member] = flatWithMembers();
    $task = Task::create(['flat_id' => $flat->id, 'title' => 'Kupić papier', 'due_date' => today()]);

    $this->actingAs($member)->patch(route('tasks.complete', $task))->assertRedirect();
    expect($task->refresh()->status)->toBe(Task::STATUS_DONE);
});

test('nie można działać na zadaniach innego mieszkania', function () {
    [$flat, $admin] = flatWithMembers();
    $other = Flat::create(['name' => 'Obce', 'invite_code' => 'OBCE01']);
    $task = Task::create(['flat_id' => $other->id, 'title' => 'Cudze', 'due_date' => today()]);

    $this->actingAs($admin)->patch(route('tasks.complete', $task))->assertForbidden();
    $this->actingAs($admin)->delete(route('tasks.destroy', $task))->assertForbidden();
});

// WF-10 Tworzenie i edycja zadań (uprawnienia administratora)

test('administrator tworzy, edytuje i usuwa zadanie', function () {
    [$flat, $admin, $member] = flatWithMembers();

    $this->actingAs($admin)->post(route('tasks.store'), [
        'title' => 'Umyć lodówkę',
        'due_date' => today()->toDateString(),
        'assigned_to' => $member->id,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $task = Task::firstWhere('title', 'Umyć lodówkę');
    expect($task)->not->toBeNull()
        ->and((int) $task->assigned_to)->toBe($member->id)
        ->and((int) $task->created_by)->toBe($admin->id);

    $this->actingAs($admin)->patch(route('tasks.update', $task), [
        'title' => 'Umyć lodówkę i zamrażarkę',
        'due_date' => today()->addDay()->toDateString(),
        'assigned_to' => '',
    ])->assertSessionHasNoErrors();

    $task->refresh();
    expect($task->title)->toBe('Umyć lodówkę i zamrażarkę')->and($task->assigned_to)->toBeNull();

    $this->actingAs($admin)->delete(route('tasks.destroy', $task));
    expect(Task::count())->toBe(0);
});

test('zwykły mieszkaniec nie może tworzyć ani edytować zadań i szablonów', function () {
    [$flat, $admin, $member] = flatWithMembers();
    $task = Task::create(['flat_id' => $flat->id, 'title' => 'X', 'due_date' => today()]);

    $this->actingAs($member)->post(route('tasks.store'), ['title' => 'Y', 'due_date' => today()->toDateString()])->assertForbidden();
    $this->actingAs($member)->patch(route('tasks.update', $task), ['title' => 'Z', 'due_date' => today()->toDateString()])->assertForbidden();
    $this->actingAs($member)->delete(route('tasks.destroy', $task))->assertForbidden();
    $this->actingAs($member)->post(route('task-templates.store'), ['title' => 'T', 'recurrence' => 'weekly'])->assertForbidden();
});

test('nie można przypisać zadania osobie spoza mieszkania', function () {
    [$flat, $admin] = flatWithMembers();
    $stranger = User::factory()->create();

    $this->actingAs($admin)->post(route('tasks.store'), [
        'title' => 'Zadanie',
        'due_date' => today()->toDateString(),
        'assigned_to' => $stranger->id,
    ])->assertSessionHasErrors('assigned_to');
});

test('szablon tygodniowy generuje zadania z rotacją mieszkańców bez duplikatów', function () {
    [$flat, $admin, $member] = flatWithMembers();

    $this->actingAs($admin)->post(route('task-templates.store'), [
        'title' => 'Wynieść śmieci',
        'recurrence' => TaskTemplate::RECURRENCE_WEEKLY,
        'rotate_assignees' => '1',
    ])->assertSessionHasNoErrors();
    $template = TaskTemplate::firstWhere('title', 'Wynieść śmieci');

    $start = CarbonImmutable::parse('2027-01-04');
    $this->actingAs($admin)->post(route('task-templates.generate', $template), [
        'start_date' => $start->toDateString(),
        'occurrences' => 4,
    ])->assertSessionHasNoErrors();

    $tasks = Task::where('task_template_id', $template->id)->orderBy('due_date')->get();
    expect($tasks)->toHaveCount(4)
        ->and($tasks->map(fn ($t) => $t->due_date->toDateString())->all())
        ->toBe(['2027-01-04', '2027-01-11', '2027-01-18', '2027-01-25'])
        ->and($tasks->pluck('assigned_to')->map(fn ($id) => (int) $id)->all())
        ->toBe([$admin->id, $member->id, $admin->id, $member->id]);

    // Ponowne generowanie tych samych terminów nie duplikuje zadań, a kolejne terminy kontynuują rotację
    $this->actingAs($admin)->post(route('task-templates.generate', $template), [
        'start_date' => $start->toDateString(),
        'occurrences' => 5,
    ]);
    $tasks = Task::where('task_template_id', $template->id)->orderBy('due_date')->get();
    expect($tasks)->toHaveCount(5)
        ->and((int) $tasks->last()->assigned_to)->toBe($admin->id);
});

test('usunięcie szablonu usuwa przyszłe niewykonane zadania, ale zostawia historię', function () {
    [$flat, $admin] = flatWithMembers();
    $template = TaskTemplate::create(['flat_id' => $flat->id, 'title' => 'Łazienka', 'recurrence' => 'weekly']);
    Task::create(['flat_id' => $flat->id, 'task_template_id' => $template->id, 'title' => 'Łazienka', 'due_date' => today()->addWeek()]);
    $done = Task::create([
        'flat_id' => $flat->id, 'task_template_id' => $template->id, 'title' => 'Łazienka',
        'due_date' => today()->subWeek(), 'status' => Task::STATUS_DONE, 'completed_at' => now(),
    ]);

    $this->actingAs($admin)->delete(route('task-templates.destroy', $template))->assertRedirect();

    expect(TaskTemplate::count())->toBe(0)
        ->and(Task::count())->toBe(1)
        ->and(Task::first()->id)->toBe($done->id);
});

test('zaległe zadanie z poprzedniego tygodnia trafia do sekcji zaległych, a z bieżącego tygodnia nie jest dublowane', function () {
    [$flat, $admin, $member] = flatWithMembers();
    $this->travelTo(CarbonImmutable::parse('2027-01-14 12:00:00')); // czwartek

    Task::create(['flat_id' => $flat->id, 'title' => 'Stare-zalegle', 'due_date' => '2027-01-05']);
    Task::create(['flat_id' => $flat->id, 'title' => 'Wtorkowe-zalegle', 'due_date' => '2027-01-12']);

    $html = $this->actingAs($member)->get('/tasks')->assertOk()->assertSee('Zaległe zadania')->getContent();

    // Liczymy widoczne tytuły (nazwa występuje też w aria-label przycisku)
    expect(substr_count($html, '>Stare-zalegle</p>'))->toBe(1)      // tylko w sekcji zaległych
        ->and(substr_count($html, '>Wtorkowe-zalegle</p>'))->toBe(1); // tylko w harmonogramie tygodnia
});
