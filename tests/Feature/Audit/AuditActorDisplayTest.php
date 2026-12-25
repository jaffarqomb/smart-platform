<?php

use App\Enums\UserRole;
use App\Filament\Resources\AuditEvents\Pages\ListAuditEvents;
use App\Models\AuditEvent;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->manager = User::factory()->withTwoFactor()->create([
        'name' => 'Omar Saleh', 'email' => 'omar@example.com', 'role' => UserRole::Management,
    ]);
    $this->actingAs($this->manager);
});

it('shows the account behind a record even when the actor had taken another name', function () {
    $this->manager->update(['name' => 'Layla Kareem']);
    AuditEvent::record($this->manager->fresh(), 'user_updated', User::class, 1, []);
    $this->manager->update(['name' => 'Omar Saleh']);

    Livewire::test(ListAuditEvents::class)
        ->assertSee('omar@example.com')
        ->assertSee("account #{$this->manager->id}")
        ->assertSee('recorded as Layla Kareem');
});

it('shows a system record without an actor', function () {
    AuditEvent::record(null, 'user_created', User::class, 1, []);

    Livewire::test(ListAuditEvents::class)->assertSee('System');
});

it('escapes a name that contains markup', function () {
    $this->manager->update(['name' => '<script>alert(1)</script>']);
    AuditEvent::record($this->manager->fresh(), 'user_updated', User::class, 1, []);
    $this->manager->update(['name' => 'Omar Saleh']);

    Livewire::test(ListAuditEvents::class)
        ->assertSee('recorded as <script>alert(1)</script>')
        ->assertDontSee('<script>alert(1)</script>', false);
});
