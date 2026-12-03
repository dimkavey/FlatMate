<?php

use App\Models\Event;
use App\Models\FlatBill;
use App\Models\Task;

// WF-12 Wspólny kalendarz wydarzeń

test('kalendarz jest dostępny z nawigacji modułów', function () {
    [$flat, $admin, $member] = flatWithMembers();

    $this->actingAs($member)->get(route('tasks.index'))
        ->assertSee(route('calendar.index'), false)
        ->assertSee('Kalendarz');
    $this->actingAs($member)->get(route('expenses.index'))
        ->assertSee(route('calendar.index'), false);
});

test('kalendarz pokazuje wydarzenia, zadania i terminy płatności z wybranego miesiąca', function () {
    [$flat, $admin, $member] = flatWithMembers();
    Event::create(['flat_id' => $flat->id, 'user_id' => $member->id, 'title' => 'Parapetówka', 'starts_at' => '2027-03-12 19:00:00']);
    Task::create(['flat_id' => $flat->id, 'title' => 'Mycie okien', 'due_date' => '2027-03-20']);
    FlatBill::create([
        'flat_id' => $flat->id, 'type' => 'rent', 'title' => 'Czynsz', 'amount' => 2000,
        'billing_month' => '2027-02', 'due_date' => '2027-03-10',
    ]);

    $this->actingAs($member)->get(route('calendar.index', ['month' => '2027-03']))
        ->assertOk()
        ->assertSee('marzec 2027')
        ->assertSee('Parapetówka')
        ->assertSee('Mycie okien')
        ->assertSee('Czynsz');
});

test('wydarzenie wielodniowe pojawia się w każdym swoim dniu', function () {
    [$flat, $admin, $member] = flatWithMembers();
    Event::create([
        'flat_id' => $flat->id, 'user_id' => $member->id, 'title' => 'Wyjazd-na-narty',
        'starts_at' => '2027-03-05 08:00:00', 'ends_at' => '2027-03-07 20:00:00',
    ]);

    $html = $this->actingAs($member)->get(route('calendar.index', ['month' => '2027-03']))->getContent();

    expect(substr_count($html, 'Wyjazd-na-narty'))->toBeGreaterThanOrEqual(3);
});

test('nieprawidłowy parametr miesiąca nie psuje strony', function () {
    [$flat, $admin, $member] = flatWithMembers();

    $this->actingAs($member)->get('/calendar?month=bzdura')->assertOk();
});

test('mieszkaniec dodaje wydarzenie, a koniec nie może być przed początkiem', function () {
    [$flat, $admin, $member] = flatWithMembers();

    $this->actingAs($member)->post(route('events.store'), [
        'title' => 'Kolacja', 'starts_at' => '2027-03-12T19:00', 'ends_at' => '2027-03-12T22:00',
    ])->assertSessionHasNoErrors();
    expect(Event::first()->user_id)->toBe($member->id);

    $this->actingAs($member)->post(route('events.store'), [
        'title' => 'Zła data', 'starts_at' => '2027-03-12T19:00', 'ends_at' => '2027-03-11T22:00',
    ])->assertSessionHasErrors('ends_at');
});

test('wydarzenie edytuje i usuwa autor lub administrator, ale nie inny mieszkaniec', function () {
    [$flat, $admin, $member] = flatWithMembers();
    $third = \App\Models\User::factory()->create(['flat_id' => $flat->id]);
    $event = Event::create(['flat_id' => $flat->id, 'user_id' => $member->id, 'title' => 'Film', 'starts_at' => '2027-03-01 20:00:00']);
    $payload = ['title' => 'Film 2', 'starts_at' => '2027-03-01T21:00'];

    $this->actingAs($third)->patch(route('events.update', $event), $payload)->assertForbidden();
    $this->actingAs($member)->patch(route('events.update', $event), $payload)->assertRedirect();
    expect($event->refresh()->title)->toBe('Film 2');

    $this->actingAs($third)->delete(route('events.destroy', $event))->assertForbidden();
    $this->actingAs($admin)->delete(route('events.destroy', $event))->assertRedirect();
    expect(Event::count())->toBe(0);
});
