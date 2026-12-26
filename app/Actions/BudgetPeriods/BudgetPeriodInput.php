<?php

namespace App\Actions\BudgetPeriods;

use App\Enums\BudgetModel;
use App\Enums\UnusedHoursPolicy;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Validates and normalises the figures of one budget period. Hours are kept to two places and BHD to three, as strings (R4.4, R5.2).
 */
class BudgetPeriodInput
{
    /**
     * Drops the policy fields that do not apply to the chosen model and policy, so a page never sends a contradiction it
     * would then be refused for. validate() stays strict: a direct call with them is still refused.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function withoutInapplicableFields(array $input, BudgetModel $budgetModel): array
    {
        $dropped = match (true) {
            $budgetModel === BudgetModel::FixedFee => ['unused_hours_policy', 'rollover_cap_hours', 'rollover_expires_on'],
            ($input['unused_hours_policy'] ?? null) !== UnusedHoursPolicy::RollOver->value => ['rollover_cap_hours', 'rollover_expires_on'],
            default => [],
        };

        return Arr::except($input, $dropped);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{base_hours: string, value_bhd: string|null, unused_hours_policy: UnusedHoursPolicy|null, rollover_cap_hours: string|null, rollover_expires_on: string|null}
     */
    public static function validate(array $input, BudgetModel $budgetModel): array
    {
        // A trailing line break passes the numeric rules but makes bcadd() throw, so white space goes first.
        $trimmed = array_map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value, $input);
        $blanksAsNull = array_map(fn (mixed $value): mixed => $value === '' ? null : $value, $trimmed);
        $rollOver = UnusedHoursPolicy::RollOver->value;

        $validated = Validator::make($blanksAsNull, [
            'base_hours' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999.99'],
            'value_bhd' => [$budgetModel === BudgetModel::FixedFee ? 'required' : 'nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:999999999.999'],
            'unused_hours_policy' => $budgetModel === BudgetModel::Retainer
                ? ['required', Rule::enum(UnusedHoursPolicy::class)]
                : ['prohibited'],
            'rollover_cap_hours' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999.99', "prohibited_unless:unused_hours_policy,{$rollOver}"],
            'rollover_expires_on' => ['nullable', 'date_format:Y-m-d', "prohibited_unless:unused_hours_policy,{$rollOver}"],
        ])->validate();

        return [
            'base_hours' => bcadd((string) $validated['base_hours'], '0', 2),
            'value_bhd' => isset($validated['value_bhd']) ? bcadd((string) $validated['value_bhd'], '0', 3) : null,
            'unused_hours_policy' => isset($validated['unused_hours_policy']) ? UnusedHoursPolicy::from($validated['unused_hours_policy']) : null,
            'rollover_cap_hours' => isset($validated['rollover_cap_hours']) ? bcadd((string) $validated['rollover_cap_hours'], '0', 2) : null,
            'rollover_expires_on' => $validated['rollover_expires_on'] ?? null,
        ];
    }
}
