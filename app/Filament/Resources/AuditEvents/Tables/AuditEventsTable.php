<?php

namespace App\Filament\Resources\AuditEvents\Tables;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AuditEventsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->dateTime()->label('When')->sortable(),
                TextColumn::make('event_type')->badge()->searchable(),
                TextColumn::make('details.actor_name')->label('Actor'),
                TextColumn::make('subject_type')->label('Subject'),
                TextColumn::make('subject_id')->label('Subject ID')->placeholder('—'),
                TextColumn::make('details')
                    ->formatStateUsing(fn (mixed $state): string => json_encode($state, JSON_UNESCAPED_UNICODE) ?: '')
                    ->wrap(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([]);
    }
}
