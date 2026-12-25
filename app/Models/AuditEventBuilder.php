<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * Refuses every bulk path that would change or remove an existing audit row. Inserts through create() are unaffected.
 *
 * @extends Builder<AuditEvent>
 */
class AuditEventBuilder extends Builder
{
    public function update(array $values)
    {
        throw $this->appendOnly();
    }

    public function updateOrInsert(array $attributes, array|callable $values = [])
    {
        throw $this->appendOnly();
    }

    public function updateFrom(array $values)
    {
        throw $this->appendOnly();
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        throw $this->appendOnly();
    }

    public function touch($column = null)
    {
        throw $this->appendOnly();
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        throw $this->appendOnly();
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        throw $this->appendOnly();
    }

    public function incrementEach(array $columns, array $extra = [])
    {
        throw $this->appendOnly();
    }

    public function decrementEach(array $columns, array $extra = [])
    {
        throw $this->appendOnly();
    }

    public function delete()
    {
        throw $this->appendOnly();
    }

    public function forceDelete()
    {
        throw $this->appendOnly();
    }

    public function truncate()
    {
        throw $this->appendOnly();
    }

    private function appendOnly(): LogicException
    {
        return new LogicException('Audit events are append-only and cannot be changed or removed in bulk.');
    }
}
