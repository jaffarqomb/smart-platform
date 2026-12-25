<?php

use App\Enums\UserRole;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\Department;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
});

it('refuses demoting the last Management user from the admin form', function () {
    Livewire::actingAs($this->management)
        ->test(EditUser::class, ['record' => $this->management->id])
        ->set('data.role', UserRole::Creative->value)
        ->set('data.department_id', Department::factory()->create()->id)
        ->call('save')
        ->assertHasFormErrors(['role']);

    expect($this->management->fresh()->role)->toBe(UserRole::Management);
});

it('offers no delete action on the user admin page', function () {
    Livewire::actingAs($this->management)
        ->test(EditUser::class, ['record' => $this->management->id])
        ->assertActionDoesNotExist('delete');
});
