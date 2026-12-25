<?php

namespace App\Filament\Resources\Users\Pages;

use App\Actions\Users\SaveUser;
use App\Actions\Users\SendPasswordSetupLink;
use App\Filament\Concerns\ReportsValidationOnForm;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class EditUser extends EditRecord
{
    use ReportsValidationOnForm;

    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('resendSetupLink')
                ->label('Resend setup link')
                ->requiresConfirmation()
                ->action(function (): void {
                    /** @var User $actor */
                    $actor = auth()->user();
                    Gate::authorize('update', $this->getRecord());

                    if (app(SendPasswordSetupLink::class)->send($this->getRecord(), $actor)) {
                        Notification::make()->success()->title('Setup link sent')->send();

                        return;
                    }

                    Notification::make()
                        ->danger()
                        ->title('The setup link was not sent')
                        ->body('Wait a minute before trying again, and check the mail settings if it keeps failing.')
                        ->persistent()
                        ->send();
                }),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var User $actor */
        $actor = auth()->user();

        try {
            return app(SaveUser::class)->update($record, $data, $actor);
        } catch (ValidationException $exception) {
            throw $this->asFormValidation($exception);
        }
    }
}
