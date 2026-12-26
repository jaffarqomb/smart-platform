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
     * Projects the viewer may see (section 4.2). Management, Account Managers and Finance/HR see every project. A Team Lead
     * sees a project where their department has a task; a Creative one where a task is theirs or their department's; a
     * Freelancer one where they hold a task (R17.5, A9).
     *
     * @param  Builder<Project>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        if ($viewer->role->seesEveryProject()) {
            return;
        }

        if ($viewer->role === UserRole::TeamLead && $viewer->department_id !== null) {
            $query->whereHas('tasks', fn (Builder $tasks) => $tasks->where('department_id', $viewer->department_id));

            return;
        }

        if ($viewer->role === UserRole::Creative) {
            $query->whereHas('tasks', fn (Builder $tasks) => $tasks->where(function (Builder $own) use ($viewer): void {
                $own->where('assignee_user_id', $viewer->id);

                if ($viewer->department_id !== null) {
                    $own->orWhere('department_id', $viewer->department_id);
                }
            }));

            return;
        }

        if ($viewer->role === UserRole::Freelancer) {
            $query->whereHas('tasks', fn (Builder $tasks) => $tasks->where('assignee_user_id', $viewer->id));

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
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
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
