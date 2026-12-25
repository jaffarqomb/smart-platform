<?php

namespace App\Models;

use App\Enums\BudgetModel;
use App\Enums\ProjectStatus;
use App\Enums\UserRole;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Written only by SaveProject. The viewer scope is the one place that decides which projects a user sees (section 5).
 *
 * @property int $id
 * @property int $client_id
 * @property int $account_manager_user_id
 * @property string $name
 * @property BudgetModel $budget_model
 * @property Carbon $deadline
 * @property ProjectStatus $status
 * @property Carbon|null $completed_at
 */
#[Fillable(['client_id', 'account_manager_user_id', 'name', 'budget_model', 'deadline', 'status', 'completed_at'])]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'budget_model' => BudgetModel::class,
            'status' => ProjectStatus::class,
            'deadline' => 'date:Y-m-d',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * Projects the viewer may see. Step 4 adds task-based access for Team Leads, Creatives and Freelancers.
     *
     * @param  Builder<Project>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        if ($viewer->role->seesEveryProject()) {
            return;
        }

        $query->whereRaw('1 = 0');
    }

    /**
     * @param  Builder<Project>  $query
     */
    public function scopeActiveRetainers(Builder $query): void
    {
        $query->where('budget_model', BudgetModel::Retainer)->where('status', ProjectStatus::Active);
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function accountManager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'account_manager_user_id');
    }

    /**
     * @return HasMany<BudgetPeriod, $this>
     */
    public function budgetPeriods(): HasMany
    {
        return $this->hasMany(BudgetPeriod::class);
    }

    /**
     * Whether this user is the project's Account Manager now, with a role that still allows it (R4.5, D9).
     */
    public function isOwnedBy(User $user): bool
    {
        return $user->role === UserRole::AccountManager && $this->account_manager_user_id === $user->id;
    }
}
