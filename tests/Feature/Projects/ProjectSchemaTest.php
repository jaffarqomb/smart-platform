<?php

use Illuminate\Support\Facades\Schema;

/*
 * R20: no pay rate, cost, margin or TOIL column in any table. Matched on whole words of the column name, so
 * "payload" or "costume" do not match.
 */
it('has no pay rate, cost, margin or TOIL column in any pilot table', function () {
    $forbiddenWords = ['pay', 'rate', 'rates', 'cost', 'costs', 'margin', 'toil', 'salary', 'bonus', 'commission', 'allowance'];

    $offending = [];
    foreach (Schema::getTableListing() as $table) {
        foreach (Schema::getColumnListing($table) as $column) {
            if (array_intersect(explode('_', strtolower($column)), $forbiddenWords) !== []) {
                $offending[] = "{$table}.{$column}";
            }
        }
    }

    expect($offending)->toBe([]);
});

it('keeps the client table to reference data', function () {
    expect(Schema::getColumnListing('clients'))->toEqualCanonicalizing(['id', 'name', 'created_at', 'updated_at']);
});
