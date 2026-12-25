<?php

namespace App\Filament\Resources\Departments\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DepartmentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('teamLead.name')->label('Team Lead')->placeholder('No lead yet'),
                TextColumn::make('creatives_count')->counts('creatives')->label('Creatives (headcount)'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
