<?php

namespace App\Filament\Pages;

use App\Actions\InterimSettings\SaveInterimSettings;
use App\Enums\InterimSettingKey;
use App\Enums\RetainerWarningBasis;
use App\Enums\UserRole;
use App\Filament\Concerns\ReportsValidationOnForm;
use App\Models\InterimSetting;
use App\Models\User;
use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Interim answers to open questions (R22). Management only; every label says interim.
 *
 * @property-read Schema $form
 */
class InterimSettings extends Page
{
    use ReportsValidationOnForm;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Interim settings';

    protected string $view = 'filament.pages.interim-settings';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('viewAny', InterimSetting::class) ?? false;
    }

    public function mount(): void
    {
        $this->form->fill([
            InterimSettingKey::OvertimeEligibleRoles->value => array_map(
                fn (UserRole $role): string => $role->value,
                InterimSetting::overtimeEligibleRoles(),
            ),
            InterimSettingKey::CountRejectedOvertimeTowardBudget->value => InterimSetting::countRejectedOvertimeTowardBudget(),
            InterimSettingKey::RetainerWarningBasis->value => InterimSetting::retainerWarningBasis()->value,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Interim settings')
                    ->description('Temporary answers while HR and Management decide. Every change is audited. None of these sets a rate or pay value.')
                    ->schema([
                        CheckboxList::make(InterimSettingKey::OvertimeEligibleRoles->value)
                            ->label(InterimSettingKey::OvertimeEligibleRoles->label())
                            ->options(self::overtimeRoleOptions()),
                        Toggle::make(InterimSettingKey::CountRejectedOvertimeTowardBudget->value)
                            ->label(InterimSettingKey::CountRejectedOvertimeTowardBudget->label()),
                        Select::make(InterimSettingKey::RetainerWarningBasis->value)
                            ->label(InterimSettingKey::RetainerWarningBasis->label())
                            ->options([
                                RetainerWarningBasis::MonthOnly->value => 'Month only',
                                RetainerWarningBasis::TotalWithRollover->value => 'Total including roll-over',
                            ])
                            ->required(),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        Gate::authorize('update', InterimSetting::class);

        /** @var User $actor */
        $actor = auth()->user();

        try {
            app(SaveInterimSettings::class)->save($this->form->getState(), $actor);
        } catch (ValidationException $exception) {
            throw $this->asFormValidation($exception);
        }

        Notification::make()->success()->title('Interim settings saved')->send();
    }

    /**
     * @return array<string, string>
     */
    private static function overtimeRoleOptions(): array
    {
        $options = [];
        foreach (InterimSetting::OVERTIME_ELIGIBLE_ROLE_OPTIONS as $role) {
            $options[$role->value] = Str::headline($role->name);
        }

        return $options;
    }
}
