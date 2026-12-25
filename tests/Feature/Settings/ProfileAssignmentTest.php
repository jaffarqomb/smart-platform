<?php

use App\Enums\UserRole;
use App\Models\Department;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->design = Department::factory()->create(['name' => 'Design']);
});

it('leaves role, department and full-time status unchanged when a Creative saves the profile', function () {
    $creative = User::factory()->create([
        'role' => UserRole::Creative,
        'department_id' => $this->design->id,
        'is_full_time' => true,
    ]);
    $this->actingAs($creative);

    Livewire::test('pages::settings.profile')
        ->set('name', 'Renamed Creative')
        ->set('email', 'renamed@example.com')
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    expect($creative->fresh())
        ->name->toBe('Renamed Creative')
        ->role->toBe(UserRole::Creative)
        ->department_id->toBe($this->design->id)
        ->is_full_time->toBeTrue();
});

it('keeps the role of a Team Lead unchanged when the profile is saved', function () {
    $lead = User::factory()->create(['role' => UserRole::TeamLead, 'department_id' => $this->design->id]);
    $this->design->forceFill(['team_lead_user_id' => $lead->id])->save();
    $this->actingAs($lead);

    Livewire::test('pages::settings.profile')
        ->set('name', $lead->name)
        ->set('email', $lead->email)
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    expect($lead->fresh()->role)->toBe(UserRole::TeamLead)
        ->and($this->design->fresh()->team_lead_user_id)->toBe($lead->id);
});

it('sends a Management user without two-factor away from the appearance page', function () {
    $management = User::factory()->create(['role' => UserRole::Management]);

    $this->actingAs($management)->get(route('appearance.edit'))->assertRedirect(route('security.edit'));
});

it('lets a Management user with two-factor reach the appearance page', function () {
    $management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);

    $this->actingAs($management)->get(route('appearance.edit'))->assertOk();
});
