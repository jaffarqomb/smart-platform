<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\UserRole;
use App\Models\Department;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Account')
                    ->description('Accounts are created here only. The person sets their own password from the emailed link.')
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('email')
                            ->email()
                            ->required()
                            ->maxLength(255),
                        Select::make('role')
                            ->options(self::roleOptions())
                            ->required()
                            ->live(),
                        Select::make('department_id')
                            ->label('Department')
                            ->options(fn (): array => Department::query()->orderBy('name')->pluck('name', 'id')->all())
                            ->visible(fn (Get $get): bool => self::roleRequiresDepartment($get('role')))
                            ->helperText('Creatives and Team Leads belong to exactly one department.'),
                        Toggle::make('is_full_time')
                            ->label('Full-time')
                            ->visible(fn (Get $get): bool => $get('role') === UserRole::Creative->value)
                            ->helperText('Used for overtime eligibility (confirmed policy).'),
                    ])
                    ->columns(2),
            ]);
    }

    /**
     * @return array<string, string>
     */
    private static function roleOptions(): array
    {
        $options = [];
        foreach (UserRole::cases() as $role) {
            $options[$role->value] = Str::headline($role->name);
        }

        return $options;
    }

    private static function roleRequiresDepartment(mixed $role): bool
    {
        return is_string($role) && UserRole::tryFrom($role)?->requiresDepartment() === true;
    }
}
