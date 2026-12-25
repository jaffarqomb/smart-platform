<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\DepartmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property int|null $team_lead_user_id
 */
#[Fillable(['name'])]
class Department extends Model
{
    /** @use HasFactory<DepartmentFactory> */
    use HasFactory;

    public function teamLead(): BelongsTo
    {
        return $this->belongsTo(User::class, 'team_lead_user_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * The creative roster. The Team Lead has the team_lead role, so is never counted (R3.5).
     *
     * @return HasMany<User, $this>
     */
    public function creatives(): HasMany
    {
        return $this->members()->where('role', UserRole::Creative);
    }
}
