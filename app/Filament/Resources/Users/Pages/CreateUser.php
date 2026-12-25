<?php

namespace App\Filament\Resources\Users\Pages;

use App\Actions\Users\SaveUser;
use App\Actions\Users\SendPasswordSetupLink;
use App\Filament\Concerns\ReportsValidationOnForm;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateUser extends CreateRecord
{
    use ReportsValidationOnForm;

    protected static string $resource = UserResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $actor */
        $actor = auth()->user();

        try {
            $user = app(SaveUser::class)->create($data, $actor);
        } catch (ValidationException $exception) {
            throw $this->asFormValidation($exception);
        }

        if (! app(SendPasswordSetupLink::class)->send($user, $actor)) {
            Notification::make()
                ->warning()
                ->title('Account created, but the setup link was not sent')
                ->body('Open the user and use "Resend setup link" once mail is working.')
                ->persistent()
                ->send();
        }

        return $user;
    }
}
