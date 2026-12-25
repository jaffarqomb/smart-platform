<?php

namespace App\Filament\Resources\Departments\Pages;

use App\Actions\Departments\SaveDepartment;
use App\Filament\Resources\Departments\DepartmentResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateDepartment extends CreateRecord
{
    protected static string $resource = DepartmentResource::class;

    /**
     * A department starts without a lead. The lead is chosen on the edit page, once the Team Lead exists.
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $actor */
        $actor = auth()->user();

        return app(SaveDepartment::class)->create($data['name'], $actor);
    }
}
