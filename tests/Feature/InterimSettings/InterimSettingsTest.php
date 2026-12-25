<?php

use App\Actions\InterimSettings\SaveInterimSettings;
use App\Enums\InterimSettingKey;
use App\Enums\RetainerWarningBasis;
use App\Enums\UserRole;
use App\Filament\Pages\InterimSettings as InterimSettingsPage;
use App\Models\AuditEvent;
use App\Models\InterimSetting;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function settingsInput(array $overrides = []): array
{
    return array_merge([
        'overtime_eligible_roles' => [UserRole::Creative->value],
        'count_rejected_overtime_toward_budget' => true,
        'retainer_warning_basis' => RetainerWarningBasis::TotalWithRollover->value,
    ], $overrides);
}

it('returns the default for each setting when no row exists', function () {
    expect(InterimSetting::overtimeEligibleRoles())->toBe([UserRole::Creative])
        ->and(InterimSetting::countRejectedOvertimeTowardBudget())->toBeTrue()
        ->and(InterimSetting::retainerWarningBasis())->toBe(RetainerWarningBasis::TotalWithRollover)
        ->and(InterimSetting::query()->count())->toBe(0);
});

it('audits a change to an interim setting', function () {
    app(SaveInterimSettings::class)->save(settingsInput([
        'retainer_warning_basis' => RetainerWarningBasis::MonthOnly->value,
    ]), $this->management);

    $event = AuditEvent::query()->where('event_type', 'interim_setting_changed')->sole();

    expect($event->details)->toMatchArray([
        'key' => 'retainer_warning_basis',
        'from' => 'total_with_rollover',
        'to' => 'month_only',
    ])
        ->and(InterimSetting::retainerWarningBasis())->toBe(RetainerWarningBasis::MonthOnly)
        ->and($event->actor_user_id)->toBe($this->management->id);
});

it('writes no audit record when a value is unchanged', function () {
    app(SaveInterimSettings::class)->save(settingsInput(), $this->management);

    expect(AuditEvent::query()->count())->toBe(0);
});

it('refuses a Freelancer as an overtime-eligible role', function () {
    $save = fn () => app(SaveInterimSettings::class)->save(
        settingsInput(['overtime_eligible_roles' => [UserRole::Freelancer->value]]),
        $this->management,
    );

    expect($save)->toThrow(ValidationException::class)
        ->and(InterimSetting::query()->count())->toBe(0);
});

it('refuses a retainer warning basis outside its options', function () {
    $save = fn () => app(SaveInterimSettings::class)->save(
        settingsInput(['retainer_warning_basis' => 'pro_rata']),
        $this->management,
    );

    expect($save)->toThrow(ValidationException::class);
});

it('refuses a non-boolean count setting', function () {
    $save = fn () => app(SaveInterimSettings::class)->save(
        settingsInput(['count_rejected_overtime_toward_budget' => 'maybe']),
        $this->management,
    );

    expect($save)->toThrow(ValidationException::class);
});

it('stores the overtime roles in a fixed order and only for the allowed options', function () {
    app(SaveInterimSettings::class)->save(settingsInput([
        'overtime_eligible_roles' => [UserRole::AccountManager->value, UserRole::Creative->value],
    ]), $this->management);

    expect(InterimSetting::valueFor(InterimSettingKey::OvertimeEligibleRoles))->toBe('creative,account_manager');
});

it('lets only Management read or change interim settings', function (UserRole $role, bool $allowed) {
    $actor = User::factory()->create(['role' => $role]);

    expect(Gate::forUser($actor)->allows('viewAny', InterimSetting::class))->toBe($allowed);
})->with([
    'management' => [UserRole::Management, true],
    'account manager' => [UserRole::AccountManager, false],
    'team lead' => [UserRole::TeamLead, false],
    'creative' => [UserRole::Creative, false],
    'finance hr' => [UserRole::FinanceHr, false],
    'freelancer' => [UserRole::Freelancer, false],
]);

it('refuses a save from a Creative', function () {
    $creative = User::factory()->create(['role' => UserRole::Creative]);

    expect(fn () => app(SaveInterimSettings::class)->save(settingsInput(), $creative))
        ->toThrow(AuthorizationException::class);
});

it('labels every interim setting as interim on screen', function () {
    foreach (InterimSettingKey::cases() as $key) {
        expect($key->label())->toContain('interim');
    }
});

it('saves the settings page for Management', function () {
    $this->actingAs($this->management);

    Livewire::test(InterimSettingsPage::class)
        ->set('data.retainer_warning_basis', RetainerWarningBasis::MonthOnly->value)
        ->call('save')
        ->assertHasNoFormErrors();

    expect(InterimSetting::retainerWarningBasis())->toBe(RetainerWarningBasis::MonthOnly);
});
