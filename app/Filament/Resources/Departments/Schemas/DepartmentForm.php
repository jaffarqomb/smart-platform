<?php

namespace App\Filament\Resources\Departments\Schemas;

use App\Enums\UserRole;
use App\Models\Department;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class DepartmentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Department')
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255),
                        Select::make('team_lead_user_id')
                            ->label('Team Lead')
                            ->helperText('Only a Team Lead who belongs to this department can lead it. Create the user first.')
                            ->options(fn (?Department $record): array => self::eligibleLeads($record))
                            ->hidden(fn (?Department $record): bool => $record === null),
                    ]),
            ]);
    }

    /**
     * @return array<int, string>
     */
    private static function eligibleLeads(?Department $record): array
    {
        if ($record === null) {
            return [];
        }

        return User::query()
            ->where('role', UserRole::TeamLead)
            ->where('department_id', $record->id)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }
}
