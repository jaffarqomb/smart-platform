<?php

use App\Actions\Departments\SaveDepartment;
use App\Enums\UserRole;
use App\Models\Department;
use App\Models\User;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->design = Department::factory()->create(['name' => 'Design']);
    $this->video = Department::factory()->create(['name' => 'Video']);
});

it('refuses a Team Lead of Video who already leads Design, even though they belong to Video', function () {
    $lead = User::factory()->create(['role' => UserRole::TeamLead, 'department_id' => $this->video->id]);
    // Set directly: the action cannot reach this state, because moving the lead clears their lead role.
    $this->design->forceFill(['team_lead_user_id' => $lead->id])->save();

    $assign = fn () => app(SaveDepartment::class)->update(
        $this->video,
        ['name' => 'Video', 'team_lead_user_id' => $lead->id],
        $this->management,
    );

    expect($assign)->toThrow(fn (ValidationException $exception) => expect($exception->errors()['team_lead_user_id'])->toBe(['This person already leads another department.']))
        ->and($this->video->fresh()->team_lead_user_id)->toBeNull();
});
