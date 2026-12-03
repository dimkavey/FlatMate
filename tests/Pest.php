<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Tworzy mieszkanie z administratorem i podanymi mieszkańcami.
 *
 * @return array{0: \App\Models\Flat, 1: \App\Models\User, 2: \App\Models\User}
 */
function flatWithMembers(): array
{
    $flat = \App\Models\Flat::create(['name' => 'Testowe M3', 'invite_code' => strtoupper(\Illuminate\Support\Str::random(6))]);
    $admin = \App\Models\User::factory()->create(['flat_id' => $flat->id, 'is_admin' => true, 'name' => 'Ala Admin']);
    $member = \App\Models\User::factory()->create(['flat_id' => $flat->id, 'is_admin' => false, 'name' => 'Bartek Mieszkaniec']);

    return [$flat, $admin, $member];
}
