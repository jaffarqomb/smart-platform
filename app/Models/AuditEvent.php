<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only record of a change (R18.2, R22.2).
 *
 * Enforced through Eloquent: instance save and delete (model events), and the query builder's bulk update,
 * delete, forceDelete, upsert, touch, increment, decrement and truncate (AuditEventBuilder). Raw DB::table()
 * access is outside this guard, and so is the null-on-delete of actor_user_id at the database level.
 *
 * @property int $id
 * @property int|null $actor_user_id
 * @property string $event_type
 * @property string $subject_type
 * @property int|null $subject_id
 * @property array<string, mixed> $details
 * @property Carbon $created_at
 */
#[Fillable(['actor_user_id', 'event_type', 'subject_type', 'subject_id', 'details'])]
class AuditEvent extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'details' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder  $query
     */
    public function newEloquentBuilder($query): AuditEventBuilder
    {
        return new AuditEventBuilder($query);
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit events are append-only and cannot be updated.'));
        static::deleting(fn () => throw new LogicException('Audit events are append-only and cannot be deleted.'));
    }

    /**
     * Write one record. Callers call this inside the same transaction as the change it describes.
     *
     * @param  array<string, mixed>  $details  Only the fields the caller chooses. Never passwords, secrets or tokens.
     */
    public static function record(?User $actor, string $eventType, string $subjectType, ?int $subjectId, array $details): self
    {
        return static::query()->create([
            'actor_user_id' => $actor?->id,
            'event_type' => $eventType,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'details' => ['actor_name' => $actor?->name] + $details,
        ]);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
