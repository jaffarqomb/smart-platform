<?php

namespace App\Filament\Resources\Clients\Pages;

use App\Actions\Clients\SaveClient;
use App\Concerns\ReportsValidationOnForm;
use App\Filament\Resources\Clients\ClientResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateClient extends CreateRecord
{
    use ReportsValidationOnForm;

    protected static string $resource = ClientResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $actor */
        $actor = auth()->user();

        try {
            return app(SaveClient::class)->create($data['name'], $actor);
        } catch (ValidationException $exception) {
            throw $this->asFormValidation($exception);
        }
    }
}
