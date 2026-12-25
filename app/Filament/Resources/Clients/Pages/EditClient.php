<?php

namespace App\Filament\Resources\Clients\Pages;

use App\Actions\Clients\SaveClient;
use App\Concerns\ReportsValidationOnForm;
use App\Filament\Resources\Clients\ClientResource;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditClient extends EditRecord
{
    use ReportsValidationOnForm;

    protected static string $resource = ClientResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var User $actor */
        $actor = auth()->user();

        try {
            return app(SaveClient::class)->update($record, $data, $actor);
        } catch (ValidationException $exception) {
            throw $this->asFormValidation($exception);
        }
    }
}
