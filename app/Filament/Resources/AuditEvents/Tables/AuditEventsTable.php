<?php

namespace App\Filament\Resources\AuditEvents\Tables;

use App\Models\AuditEvent;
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
                // The account is the evidence: people can change their own name, so the recorded name alone could mislead.
                TextColumn::make('actor.name')
                    ->label('Actor')
                    ->placeholder('System')
                    ->description(fn (AuditEvent $record): ?string => self::actorAccount($record)),
                TextColumn::make('subject_type')->label('Subject'),
                TextColumn::make('subject_id')->label('Subject ID')->placeholder('—'),
                TextColumn::make('details')
                    ->formatStateUsing(fn (mixed $state): string => json_encode($state, JSON_UNESCAPED_UNICODE) ?: '')
                    ->wrap(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([]);
    }

    private static function actorAccount(AuditEvent $record): ?string
    {
        if ($record->actor === null) {
            return null;
        }

        $account = "{$record->actor->email}, account #{$record->actor->id}";
        $recordedName = $record->details['actor_name'] ?? null;

        return $recordedName === $record->actor->name ? $account : "{$account}, recorded as {$recordedName}";
    }
}
