<?php

namespace App\Concerns;

use Illuminate\Validation\ValidationException;

/**
 * Actions validate by field name. A form shows each message under its own field, so the names are mapped to the
 * form's state path. A message whose field the form does not render is reported page-wide under the "page" key.
 * Each message is also kept under its plain field name, which no input binds, so it is not shown twice.
 */
trait ReportsValidationOnForm
{
    /**
     * @param  string  $prefix  the form's state path, such as data, form or periodForms.7
     * @param  list<string>|null  $shownFields  fields the form renders; null maps every field
     */
    protected function asFormValidation(ValidationException $exception, string $prefix = 'data', ?array $shownFields = null): ValidationException
    {
        $errors = [];
        foreach ($exception->errors() as $field => $messages) {
            $isShown = $shownFields === null || in_array($field, $shownFields, true);
            $key = $isShown ? "{$prefix}.{$field}" : 'page';
            $errors[$key] = [...($errors[$key] ?? []), ...$messages];
            // The field name stays in the bag as well, so a caller can ask for a field's message by its name.
            $errors[$field] = [...($errors[$field] ?? []), ...$messages];
        }

        return ValidationException::withMessages($errors);
    }
}
