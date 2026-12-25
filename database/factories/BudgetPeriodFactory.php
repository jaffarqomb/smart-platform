<?php

namespace Database\Factories;

use App\Enums\UnusedHoursPolicy;
use App\Models\BudgetPeriod;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BudgetPeriod>
 */
class BudgetPeriodFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'period_start' => '2027-01-01',
            'period_end' => '2027-01-31',
            'base_hours' => '40.00',
            'value_bhd' => null,
            'unused_hours_policy' => UnusedHoursPolicy::Expire,
            'rollover_cap_hours' => null,
            'rollover_expires_on' => null,
        ];
    }
}
