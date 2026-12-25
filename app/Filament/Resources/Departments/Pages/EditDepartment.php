<?php

namespace App\Filament\Resources\Departments\Pages;

use App\Actions\Departments\SaveDepartment;
use App\Filament\Concerns\ReportsValidationOnForm;
use App\Filament\Resources\Departments\DepartmentResource;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditDepartment extends EditRecord
{
    use ReportsValidationOnForm;

    protected static string $resource = DepartmentResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var User $actor */
        $actor = auth()->user();

        try {
            return app(SaveDepartment::class)->update($record, $data, $actor);
        } catch (ValidationException $exception) {
            throw $this->asFormValidation($exception);
        }
    }
}
