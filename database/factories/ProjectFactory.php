<?php

namespace Database\Factories;

use App\Enums\BudgetModel;
use App\Enums\ProjectStatus;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'account_manager_user_id' => User::factory()->state(['role' => UserRole::AccountManager]),
            'name' => fake()->unique()->words(3, true),
            'budget_model' => BudgetModel::FixedFee,
            'deadline' => fake()->dateTimeBetween('+1 month', '+1 year')->format('Y-m-d'),
            'status' => ProjectStatus::Active,
            'completed_at' => null,
        ];
    }

    public function retainer(): static
    {
        return $this->state(fn (array $attributes) => ['budget_model' => BudgetModel::Retainer]);
    }

    public function complete(): static
    {
        return $this->state(fn (array $attributes) => ['status' => ProjectStatus::Complete, 'completed_at' => now()]);
    }
}
