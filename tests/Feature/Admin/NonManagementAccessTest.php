<?php

use App\Actions\Departments\SaveDepartment;
use App\Actions\InterimSettings\SaveInterimSettings;
use App\Actions\Users\SaveUser;
use App\Actions\Users\SendPasswordSetupLink;
use App\Enums\RetainerWarningBasis;
use App\Enums\UserRole;
use App\Filament\Pages\InterimSettings as InterimSettingsPage;
use App\Models\Department;
use App\Models\InterimSetting;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->design = Department::factory()->create(['name' => 'Design']);
    $this->target = User::factory()->create(['role' => UserRole::Freelancer, 'email' => 'target@example.com']);
});

/**
 * Every admin page, including record pages, for the seeded department and target user.
 *
 * @return list<string>
 */
function adminPagePaths(User $target, Department $department): array
{
    return [
        '/admin',
        '/admin/users',
        '/admin/users/create',
        "/admin/users/{$target->id}/edit",
        '/admin/departments',
        '/admin/departments/create',
        "/admin/departments/{$department->id}/edit",
        '/admin/audit-events',
        '/admin/interim-settings',
    ];
}

/**
 * The roles other than Management, each as a dataset row.
 *
 * @return list<array{UserRole}>
 */
function nonManagementRoles(): array
{
    return array_map(
        fn (UserRole $role): array => [$role],
        array_values(array_filter(UserRole::cases(), fn (UserRole $role): bool => $role !== UserRole::Management)),
    );
}

it('refuses every admin page with 403 to a non-Management role', function (UserRole $role) {
    $user = User::factory()->create(['role' => $role]);

    foreach (adminPagePaths($this->target, $this->design) as $path) {
        $this->actingAs($user)->get($path)->assertForbidden();
    }
})->with(nonManagementRoles());

it('redirects a guest from every admin page to login', function () {
    foreach (adminPagePaths($this->target, $this->design) as $path) {
        $this->get($path)->assertRedirect('/login');
    }
});

it('refuses a Livewire update on an admin page to a non-Management role', function (UserRole $role) {
    $page = $this->actingAs($this->management)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get('/admin/interim-settings')
        ->assertOk()
        ->getContent();
    preg_match('/wire:snapshot="([^"]+)"/', $page, $match);
    $snapshot = html_entity_decode($match[1], ENT_QUOTES);

    $user = User::factory()->create(['role' => $role]);
    $response = $this->actingAs($user)
        ->withHeader('X-Livewire', 'true')
        ->postJson(route('default-livewire.update'), [
            'components' => [[
                'snapshot' => $snapshot,
                'updates' => ['data.retainer_warning_basis' => RetainerWarningBasis::MonthOnly->value],
                'calls' => [['path' => '', 'method' => 'save', 'params' => []]],
            ]],
        ]);

    $response->assertForbidden();
    expect(InterimSetting::query()->count())->toBe(0);
})->with(nonManagementRoles());

it('stores no interim setting from a Livewire save by a non-Management role', function (UserRole $role) {
    $user = User::factory()->create(['role' => $role]);

    Livewire::actingAs($user)
        ->test(InterimSettingsPage::class)
        ->set('data.retainer_warning_basis', RetainerWarningBasis::MonthOnly->value)
        ->call('save');

    expect(InterimSetting::query()->count())->toBe(0);
})->with(nonManagementRoles());

it('refuses every write action called directly by a non-Management role and changes nothing', function (UserRole $role) {
    Notification::fake();
    $actor = User::factory()->create(['role' => $role, 'department_id' => $this->design->id]);

    $writes = [
        fn () => app(SaveUser::class)->create([
            'name' => 'Intruder', 'email' => 'intruder@example.com', 'role' => UserRole::Creative->value, 'department_id' => $this->design->id,
        ], $actor),
        fn () => app(SaveUser::class)->update($this->target, [
            'name' => $this->target->name, 'email' => $this->target->email, 'role' => UserRole::Creative->value, 'department_id' => $this->design->id,
        ], $actor),
        fn () => app(SaveDepartment::class)->create('Intruders', $actor),
        fn () => app(SaveDepartment::class)->update($this->design, ['name' => 'Renamed'], $actor),
        fn () => app(SaveInterimSettings::class)->save([
            'overtime_eligible_roles' => [UserRole::Creative->value],
            'count_rejected_overtime_toward_budget' => false,
            'retainer_warning_basis' => RetainerWarningBasis::MonthOnly->value,
        ], $actor),
        fn () => app(SendPasswordSetupLink::class)->send($this->target, $actor),
    ];

    foreach ($writes as $write) {
        expect($write)->toThrow(AuthorizationException::class);
    }

    expect(User::query()->where('email', 'intruder@example.com')->exists())->toBeFalse()
        ->and($this->target->fresh()->role)->toBe(UserRole::Freelancer)
        ->and($this->design->fresh()->name)->toBe('Design')
        ->and(Department::query()->where('name', 'Intruders')->exists())->toBeFalse()
        ->and(InterimSetting::query()->count())->toBe(0);
    Notification::assertNothingSent();
})->with(nonManagementRoles());
