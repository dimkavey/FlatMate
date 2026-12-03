<?php

use App\Models\Event;
use App\Models\Expense;
use App\Models\ExpensePayment;
use App\Models\FlatBill;
use App\Models\FlatBillPayment;
use App\Models\Task;
use App\Models\TaskTemplate;
use App\Models\User;
use Carbon\CarbonImmutable;

/*
 * Testy regresji dla błędów z rejestru (BŁ-01 … BŁ-12) z dokumentacji testów systemu.
 * Każdy test najpierw odtwarzał błąd (RED), a po poprawce przechodzi (GREEN).
 */

function addMember($flat, string $name): User
{
    return User::factory()->create(['flat_id' => $flat->id, 'is_admin' => false, 'name' => $name]);
}

test('BŁ-01 ponowne oznaczenie wykonanego zadania nie nadpisuje wykonawcy ani czasu', function () {
    [$flat, $admin, $member] = flatWithMembers();
    $task = Task::create(['flat_id' => $flat->id, 'title' => 'Śmieci', 'due_date' => today(), 'assigned_to' => $member->id]);

    $this->travelTo(now()->setTime(10, 0));
    $this->actingAs($member)->patch(route('tasks.complete', $task));
    $this->travelTo(now()->addMinutes(5));
    $this->actingAs($admin)->patch(route('tasks.complete', $task))->assertSessionHas('success');

    $task->refresh();
    expect((int) $task->completed_by)->toBe($member->id)
        ->and($task->completed_at->format('H:i'))->toBe('10:00');
});

test('BŁ-02 kalendarz 31. dnia miesiąca pokazuje żądany miesiąc (luty), a nie następny', function () {
    [$flat, $admin] = flatWithMembers();
    $this->travelTo(CarbonImmutable::parse('2027-01-31 12:00'));

    $this->actingAs($admin)->get('/calendar?month=2027-02')->assertOk()->assertSee('luty 2027');
});

test('BŁ-03 termin płatności rachunku dodanego 31. dnia to 10. dzień następnego miesiąca', function () {
    [$flat, $admin] = flatWithMembers();
    $this->travelTo(CarbonImmutable::parse('2027-01-31 12:00'));

    $this->actingAs($admin)->post(route('flat-bills.store'), ['type' => 'rent', 'billing_month' => '2027-02', 'amount' => 3000]);

    expect(FlatBill::first()->due_date->toDateString())->toBe('2027-03-10');
});

test('BŁ-04 gdy administrator opuszcza mieszkanie, rola przechodzi na kolejnego mieszkańca', function () {
    [$flat, $admin, $member] = flatWithMembers();

    $this->actingAs($admin)->post(route('flat.leave'));

    expect($admin->refresh()->flat_id)->toBeNull()
        ->and((bool) $member->refresh()->is_admin)->toBeTrue();
});

test('BŁ-05 otwarte zadania osoby opuszczającej mieszkanie wracają do puli „Ktokolwiek”', function () {
    [$flat, $admin, $member] = flatWithMembers();
    $open = Task::create(['flat_id' => $flat->id, 'title' => 'Otwarte', 'due_date' => today()->addDay(), 'assigned_to' => $member->id]);
    $done = Task::create([
        'flat_id' => $flat->id, 'title' => 'Zrobione', 'due_date' => today()->subDay(), 'assigned_to' => $member->id,
        'status' => Task::STATUS_DONE, 'completed_at' => now(), 'completed_by' => $member->id,
    ]);

    $this->actingAs($member)->post(route('flat.leave'));

    expect($open->refresh()->assigned_to)->toBeNull()
        ->and((int) $done->refresh()->assigned_to)->toBe($member->id); // historia zostaje
});

test('BŁ-06 wyświetlenie ekranu rozliczeń niczego nie zapisuje w bazie', function () {
    [$flat, $admin, $member] = flatWithMembers();
    $this->actingAs($admin)->post(route('expenses.store'), ['title' => 'Zakupy', 'amount' => 90, 'category' => 'Jedzenie']);
    addMember($flat, 'Kasia');
    $before = ExpensePayment::count();

    $this->actingAs($admin)->get(route('expenses.index'))->assertOk();

    expect(ExpensePayment::count())->toBe($before);
});

test('BŁ-07 rachunek jest opłacony, gdy zapłacą wszyscy mieszkańcy (udział administratora od razu opłacony)', function () {
    [$flat, $admin, $member] = flatWithMembers();
    $this->actingAs($admin)->post(route('flat-bills.store'), ['type' => 'electricity', 'billing_month' => '2027-01', 'amount' => 300]);
    $bill = FlatBill::first();

    expect($bill->payments()->where('user_id', $admin->id)->value('status'))->toBe(FlatBillPayment::STATUS_PAID);

    $this->actingAs($member)->post(route('flat-bills.submit-payment', $bill));
    $payment = $bill->payments()->where('user_id', $member->id)->first();
    $this->actingAs($admin)->patch(route('flat-bill-payments.approve', $payment));

    expect($bill->refresh()->is_paid)->toBeTrue();
});

test('BŁ-08 nowy mieszkaniec nie ma długu za wcześniejsze wydatki, a udziały starych wydatków się nie zmieniają', function () {
    [$flat, $admin, $member] = flatWithMembers();
    $kasia = addMember($flat, 'Kasia');
    $this->actingAs($admin)->post(route('expenses.store'), ['title' => 'Zakupy', 'amount' => 120, 'category' => 'Jedzenie']);
    $expense = Expense::first();

    $newcomer = addMember($flat, 'Nowy');
    $this->actingAs($newcomer)->get(route('expenses.index'))->assertOk()->assertDontSee('Zakupy (Jedzenie)');
    expect($expense->payments()->where('user_id', $newcomer->id)->exists())->toBeFalse();

    // Kasia nadal ma do oddania 40,00 zł (120 zł / 3 osoby w chwili zakupu), a nie 30,00 zł
    $this->actingAs($kasia)->get(route('expenses.index'))->assertSee('40,00');
    expect((float) $expense->payments()->where('user_id', $kasia->id)->value('amount'))->toBe(40.0);
});

test('BŁ-08 edycja kwoty wydatku przelicza udziały tych samych uczestników (TS-03 krok 5)', function () {
    [$flat, $admin, $member] = flatWithMembers();
    addMember($flat, 'Kasia');
    $this->actingAs($admin)->post(route('expenses.store'), ['title' => 'Zakupy', 'amount' => 90, 'category' => 'Jedzenie']);
    $expense = Expense::first();

    $this->actingAs($admin)->patch(route('expenses.update', $expense), ['title' => 'Zakupy', 'amount' => 120, 'category' => 'Jedzenie']);

    expect($expense->payments()->pluck('amount')->map(fn ($a) => (float) $a)->unique()->values()->all())->toBe([40.0]);
});

test('BŁ-09 nieprawidłowy miesiąc w kalendarzu (2026-13) pokazuje bieżący miesiąc', function () {
    [$flat, $admin] = flatWithMembers();
    $this->travelTo(CarbonImmutable::parse('2026-12-03 12:00'));

    $this->actingAs($admin)->get('/calendar?month=2026-13')->assertOk()->assertSee('grudzień 2026')->assertDontSee('styczeń 2027');
});

test('BŁ-10 drugi rachunek tego samego typu za ten sam miesiąc jest odrzucany, kwota się nie zmienia', function () {
    [$flat, $admin] = flatWithMembers();
    $this->actingAs($admin)->post(route('flat-bills.store'), ['type' => 'electricity', 'billing_month' => '2027-01', 'amount' => 300]);

    $this->actingAs($admin)->post(route('flat-bills.store'), ['type' => 'electricity', 'billing_month' => '2027-01', 'amount' => 1])
        ->assertSessionHasErrors('billing_month');

    expect((float) FlatBill::first()->amount)->toBe(300.0)->and(FlatBill::count())->toBe(1);
});

test('BŁ-11 zmiana miesiąca rachunku na zajęty daje komunikat walidacji zamiast błędu 500', function () {
    [$flat, $admin] = flatWithMembers();
    $this->actingAs($admin)->post(route('flat-bills.store'), ['type' => 'rent', 'billing_month' => '2027-01', 'amount' => 3000]);
    $this->actingAs($admin)->post(route('flat-bills.store'), ['type' => 'rent', 'billing_month' => '2027-02', 'amount' => 3000]);
    $february = FlatBill::where('billing_month', '2027-02')->first();

    $this->actingAs($admin)->patch(route('flat-bills.update', $february), ['billing_month' => '2027-01', 'amount' => 3000])
        ->assertStatus(302)
        ->assertSessionHasErrors('billing_month');
});

test('BŁ-12 generowanie zadań z szablonu przyjmuje od 1 do 26 powtórzeń (TN-05d)', function () {
    [$flat, $admin] = flatWithMembers();
    $template = TaskTemplate::create(['flat_id' => $flat->id, 'title' => 'Łazienka', 'recurrence' => 'weekly']);

    foreach ([0, 27] as $invalid) {
        $this->actingAs($admin)->post(route('task-templates.generate', $template), ['start_date' => '2027-01-04', 'occurrences' => $invalid])
            ->assertSessionHasErrors('occurrences');
    }
    $this->actingAs($admin)->post(route('task-templates.generate', $template), ['start_date' => '2027-01-04', 'occurrences' => 26])
        ->assertSessionHasNoErrors();

    expect(Task::count())->toBe(26);
});
