<?php

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

it('creates the management test account only on a local machine', function (string $environment, int $accounts) {
    $this->app->detectEnvironment(fn (): string => $environment);

    // Called directly: db:seed would stop at its own production prompt and hide a missing guard.
    app(DatabaseSeeder::class)->run();

    expect(User::query()->where('role', UserRole::Management)->count())->toBe($accounts);
})->with([
    'local' => ['local', 1],
    'staging' => ['staging', 0],
    'production' => ['production', 0],
]);
