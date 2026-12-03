<?php

use App\Models\Announcement;
use App\Models\Flat;

// WF-11 Ogłoszenia mieszkania

test('mieszkaniec publikuje ogłoszenie widoczne dla współlokatorów', function () {
    [$flat, $admin, $member] = flatWithMembers();

    $this->actingAs($member)->post(route('announcements.store'), [
        'title' => 'Pralka zepsuta',
        'body' => 'Serwis przyjdzie w czwartek.',
    ])->assertRedirect(route('announcements.index'));

    $this->actingAs($admin)->get(route('announcements.index'))
        ->assertOk()
        ->assertSee('Pralka zepsuta')
        ->assertSee('Serwis przyjdzie w czwartek.');
});

test('tylko autor może edytować ogłoszenie', function () {
    [$flat, $admin, $member] = flatWithMembers();
    $announcement = Announcement::create(['flat_id' => $flat->id, 'user_id' => $member->id, 'title' => 'A', 'body' => 'B']);

    $this->actingAs($admin)->patch(route('announcements.update', $announcement), ['title' => 'Hack', 'body' => 'x'])->assertForbidden();
    $this->actingAs($member)->patch(route('announcements.update', $announcement), ['title' => 'Nowy', 'body' => 'Treść'])->assertRedirect();

    expect($announcement->refresh()->title)->toBe('Nowy');
});

test('ogłoszenie usuwa autor lub administrator, ale nie inny mieszkaniec', function () {
    [$flat, $admin, $member] = flatWithMembers();
    $third = \App\Models\User::factory()->create(['flat_id' => $flat->id]);
    $byMember = Announcement::create(['flat_id' => $flat->id, 'user_id' => $member->id, 'title' => 'A', 'body' => 'B']);
    $another = Announcement::create(['flat_id' => $flat->id, 'user_id' => $member->id, 'title' => 'C', 'body' => 'D']);

    $this->actingAs($third)->delete(route('announcements.destroy', $byMember))->assertForbidden();
    $this->actingAs($member)->delete(route('announcements.destroy', $byMember))->assertRedirect();
    $this->actingAs($admin)->delete(route('announcements.destroy', $another))->assertRedirect();

    expect(Announcement::count())->toBe(0);
});

test('tylko administrator przypina ogłoszenia, a przypięte są na górze', function () {
    [$flat, $admin, $member] = flatWithMembers();
    $old = Announcement::create(['flat_id' => $flat->id, 'user_id' => $member->id, 'title' => 'Stare ważne', 'body' => 'x']);
    $old->forceFill(['created_at' => now()->subDays(3)])->save();
    Announcement::create(['flat_id' => $flat->id, 'user_id' => $member->id, 'title' => 'Świeże', 'body' => 'y']);

    $this->actingAs($member)->patch(route('announcements.pin', $old))->assertForbidden();
    $this->actingAs($admin)->patch(route('announcements.pin', $old))->assertRedirect();

    expect($old->refresh()->is_pinned)->toBeTrue();
    $this->actingAs($member)->get(route('announcements.index'))->assertSeeInOrder(['Stare ważne', 'Świeże']);
});

test('zwykły mieszkaniec nie przypnie ogłoszenia przy tworzeniu', function () {
    [$flat, $admin, $member] = flatWithMembers();

    $this->actingAs($member)->post(route('announcements.store'), ['title' => 'T', 'body' => 'B', 'is_pinned' => '1']);

    expect(Announcement::first()->is_pinned)->toBeFalse();
});

test('ogłoszenia innego mieszkania są niewidoczne i chronione', function () {
    [$flat, $admin] = flatWithMembers();
    $other = Flat::create(['name' => 'Obce', 'invite_code' => 'OBCE02']);
    $foreign = Announcement::create(['flat_id' => $other->id, 'title' => 'Tajne', 'body' => 'x']);

    $this->actingAs($admin)->get(route('announcements.index'))->assertDontSee('Tajne');
    $this->actingAs($admin)->delete(route('announcements.destroy', $foreign))->assertForbidden();
});
