<?php

use App\Models\TaskTemplate;
use App\Services\TaskScheduler;
use Carbon\CarbonImmutable;

/*
 * Testy jednostkowe: TaskScheduler::dates() — czysta funkcja bez bazy danych,
 * wyliczająca terminy kolejnych wystąpień zadania z szablonu.
 */

function datesOf(string $recurrence, string $start, int $count): array
{
    return array_map(
        fn (CarbonImmutable $d) => $d->toDateString(),
        (new TaskScheduler())->dates($recurrence, CarbonImmutable::parse($start), $count)
    );
}

test('co tydzień: kolejne terminy co 7 dni', function () {
    expect(datesOf(TaskTemplate::RECURRENCE_WEEKLY, '2027-01-04', 3))
        ->toBe(['2027-01-04', '2027-01-11', '2027-01-18']);
});

test('codziennie: kolejne dni', function () {
    expect(datesOf(TaskTemplate::RECURRENCE_DAILY, '2027-02-27', 3))
        ->toBe(['2027-02-27', '2027-02-28', '2027-03-01']);
});

test('co miesiąc od 31 stycznia: koniec lutego, bez przeskoku do marca', function () {
    expect(datesOf(TaskTemplate::RECURRENCE_MONTHLY, '2027-01-31', 3))
        ->toBe(['2027-01-31', '2027-02-28', '2027-03-31']);
});

test('jednorazowo: zawsze jeden termin, niezależnie od liczby powtórzeń', function () {
    expect(datesOf(TaskTemplate::RECURRENCE_NONE, '2027-05-10', 5))->toBe(['2027-05-10']);
});
