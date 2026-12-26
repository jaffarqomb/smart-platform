<?php

namespace Database\Factories;

use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Models\Department;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'department_id' => null,
            'assignee_user_id' => null,
            'created_by_user_id' => User::factory()->state(['role' => UserRole::AccountManager]),
            'title' => fake()->unique()->words(3, true),
            'external_link' => null,
            'planned_hours' => fake()->randomFloat(2, 1, 40),
            'due_date' => fake()->dateTimeBetween('+1 week', '+2 months')->format('Y-m-d'),
            'status' => TaskStatus::Todo,
        ];
    }

    public function forDepartment(Department|int $department): static
    {
        return $this->state(fn (array $attributes) => ['department_id' => $department instanceof Department ? $department->id : $department]);
    }

    public function assignedTo(User $user): static
    {
        return $this->state(fn (array $attributes) => ['assignee_user_id' => $user->id]);
    }

    public function done(): static
    {
        return $this->state(fn (array $attributes) => ['status' => TaskStatus::Done]);
    }
}
