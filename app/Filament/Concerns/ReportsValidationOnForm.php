<?php

namespace App\Filament\Concerns;

use Illuminate\Validation\ValidationException;

/**
 * Actions validate by field name; Filament shows form errors under the state path (data.*).
 */
trait ReportsValidationOnForm
{
    protected function asFormValidation(ValidationException $exception): ValidationException
    {
        $errors = collect($exception->errors())
            ->mapWithKeys(fn (array $messages, string $field): array => ["data.{$field}" => $messages])
            ->all();

        return ValidationException::withMessages($errors);
    }
}
