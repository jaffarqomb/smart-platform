<?php

namespace App\Models;

use App\Enums\UnusedHoursPolicy;
use Database\Factories\BudgetPeriodFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Written only by the budget period actions. Hours are decimal(5,2) and BHD decimal(12,3); both are read as strings.
 *
 * @property int $id
 * @property int $project_id
 * @property Carbon $period_start
 * @property Carbon $period_end
 * @property string $base_hours
 * @property string|null $value_bhd
 * @property UnusedHoursPolicy|null $unused_hours_policy
 * @property string|null $rollover_cap_hours
 * @property Carbon|null $rollover_expires_on
 */
#[Fillable(['project_id', 'period_start', 'period_end', 'base_hours', 'value_bhd', 'unused_hours_policy', 'rollover_cap_hours', 'rollover_expires_on'])]
class BudgetPeriod extends Model
{
    /** @use HasFactory<BudgetPeriodFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_start' => 'date:Y-m-d',
            'period_end' => 'date:Y-m-d',
            'base_hours' => 'decimal:2',
            'value_bhd' => 'decimal:3',
            'unused_hours_policy' => UnusedHoursPolicy::class,
            'rollover_cap_hours' => 'decimal:2',
            'rollover_expires_on' => 'date:Y-m-d',
        ];
    }

    /**
     * Periods of projects the viewer may see.
     *
     * @param  Builder<BudgetPeriod>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        $query->whereIn('project_id', Project::query()->visibleTo($viewer)->select('id'));
    }

    /**
     * The fields a Management or Account Manager change is audited on, in their stored form.
     *
     * @return array<string, string|null>
     */
    public function editableState(): array
    {
        return [
            'base_hours' => $this->base_hours,
            'value_bhd' => $this->value_bhd,
            'unused_hours_policy' => $this->unused_hours_policy?->value,
            'rollover_cap_hours' => $this->rollover_cap_hours,
            'rollover_expires_on' => $this->rollover_expires_on?->toDateString(),
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
