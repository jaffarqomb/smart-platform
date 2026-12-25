<?php

use App\Actions\Clients\SaveClient;
use App\Enums\UserRole;
use App\Models\AuditEvent;
use App\Models\Client;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->accountManager = User::factory()->create(['role' => UserRole::AccountManager]);
});

it('lets Management create a client and writes an audit record', function () {
    $client = app(SaveClient::class)->create('Gulf Media', $this->management);

    expect($client->name)->toBe('Gulf Media')
        ->and(AuditEvent::query()->where('event_type', 'client_created')->sole()->subject_id)->toBe($client->id);
});

it('refuses a client create by every role except Management', function (UserRole $role) {
    $user = User::factory()->create(['role' => $role]);

    expect(fn () => app(SaveClient::class)->create('Gulf Media', $user))->toThrow(AuthorizationException::class);
    expect(Client::query()->count())->toBe(0);
})->with(fn () => array_map(
    fn (UserRole $role): array => [$role],
    array_values(array_filter(UserRole::cases(), fn (UserRole $role): bool => $role !== UserRole::Management)),
));

it('lets an Account Manager list clients for a project but not change them', function () {
    $client = Client::factory()->create();

    expect($this->accountManager->can('viewAny', Client::class))->toBeTrue()
        ->and($this->accountManager->can('update', $client))->toBeFalse()
        ->and($this->accountManager->can('create', Client::class))->toBeFalse();
});

it('refuses a client name that is blank or already used', function () {
    Client::factory()->create(['name' => 'Gulf Media']);

    expect(fn () => app(SaveClient::class)->create('   ', $this->management))->toThrow(ValidationException::class)
        ->and(fn () => app(SaveClient::class)->create('Gulf Media', $this->management))->toThrow(ValidationException::class);
});

it('writes no audit record when a client is saved with its stored name', function () {
    $client = Client::factory()->create(['name' => 'Gulf Media']);

    app(SaveClient::class)->update($client, ['name' => 'Gulf Media'], $this->management);

    expect(AuditEvent::query()->count())->toBe(0);
});

it('has no route for a client outside the Management admin panel', function () {
    $clientRoutes = collect(Route::getRoutes())
        ->map(fn ($route): string => $route->uri())
        ->filter(fn (string $uri): bool => str_contains($uri, 'client'))
        ->reject(fn (string $uri): bool => str_starts_with($uri, 'admin/'));

    expect($clientRoutes)->toBeEmpty();
});

it('refuses the client admin pages to an Account Manager and opens them for Management', function () {
    $this->actingAs($this->accountManager)->get('/admin/clients')->assertForbidden();
    $this->actingAs($this->management)->get('/admin/clients')->assertOk();
});
