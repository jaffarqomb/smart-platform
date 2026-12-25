<?php

namespace App\Models;

use App\Enums\InterimSettingKey;
use App\Enums\RetainerWarningBasis;
use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Interim answers to open questions (R22). Only the keys in InterimSettingKey exist; none holds a rate or pay value.
 *
 * @property string $key
 * @property string $value
 * @property int|null $changed_by_user_id
 * @property Carbon $changed_at
 */
#[Fillable(['key', 'value', 'changed_by_user_id', 'changed_at'])]
class InterimSetting extends Model
{
    /**
     * Freelancers are never eligible: their exclusion is confirmed policy (Q5).
     *
     * @var list<UserRole>
     */
    public const OVERTIME_ELIGIBLE_ROLE_OPTIONS = [
        UserRole::Creative,
        UserRole::TeamLead,
        UserRole::AccountManager,
    ];

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'changed_at' => 'datetime',
        ];
    }

    /**
     * The stored value for a key, or its default when no row exists.
     */
    public static function valueFor(InterimSettingKey $key): string
    {
        return static::query()->whereKey($key->value)->value('value') ?? $key->defaultValue();
    }

    /**
     * @return list<UserRole>
     */
    public static function overtimeEligibleRoles(): array
    {
        $values = array_filter(explode(',', static::valueFor(InterimSettingKey::OvertimeEligibleRoles)));

        return array_map(fn (string $value): UserRole => UserRole::from($value), $values);
    }

    public static function countRejectedOvertimeTowardBudget(): bool
    {
        return static::valueFor(InterimSettingKey::CountRejectedOvertimeTowardBudget) === '1';
    }

    public static function retainerWarningBasis(): RetainerWarningBasis
    {
        return RetainerWarningBasis::from(static::valueFor(InterimSettingKey::RetainerWarningBasis));
    }
}
