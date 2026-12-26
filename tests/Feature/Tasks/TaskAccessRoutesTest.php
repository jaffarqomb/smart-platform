<?php

use App\Enums\UserRole;
use App\Models\Department;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Carbon;

/*
 * Which roles may open the task pages at all (section 7.2: /my-tasks is for Creative and Freelancer; R1 acceptance: each
 * role gets its own home and no other screen; R7.3 and section 4.2 for the project-scoped board).
 */
beforeEach(function () {
    $this->travelTo(Carbon::create(2026, 12, 27, 9, 0, 0, 'Asia/Bahrain'));

    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->owner = User::factory()->create(['role' => UserRole::AccountManager]);
    $this->design = Department::factory()->create(['name' => 'Design']);
    $this->lead = User::factory()->create(['role' => UserRole::TeamLead, 'department_id' => $this->design->id]);
    $this->creative = User::factory()->create(['role' => UserRole::Creative, 'department_id' => $this->design->id]);
    $this->freelancer = User::factory()->create(['role' => UserRole::Freelancer]);
    $this->finance = User::factory()->create(['role' => UserRole::FinanceHr]);

    $this->project = Project::factory()->create(['account_manager_user_id' => $this->owner->id, 'name' => 'Spring campaign']);
    Task::factory()->for($this->project)->forDepartment($this->design)->assignedTo($this->creative)->create(['title' => 'Logo sketches']);
    Task::factory()->for($this->project)->assignedTo($this->freelancer)->create(['title' => 'Freelance copy']);
});

it('opens my tasks for a Creative and a Freelancer', function (string $who) {
    $this->actingAs($this->{$who})->get(route('tasks.mine'))->assertOk();
})->with(['creative', 'freelancer']);

it('refuses my tasks to Management, Account Managers, Team Leads and Finance/HR, whose home is elsewhere (section 7.2)', function (string $who) {
    $this->actingAs($this->{$who})->get(route('tasks.mine'))->assertForbidden();
})->with(['management', 'owner', 'lead', 'finance']);

it('shows the project board to an Account Manager and a Team Lead of a department on it', function (string $who) {
    $this->actingAs($this->{$who})->get(route('projects.tasks', $this->project))->assertOk()->assertSee('Logo sketches');
})->with(['owner', 'lead']);

it('refuses Finance/HR the project task board (matrix: See tasks is none)', function () {
    $this->actingAs($this->finance)->get(route('projects.tasks', $this->project))->assertForbidden();
});

it('refuses a guest every task route', function () {
    $this->get(route('projects.tasks', $this->project))->assertRedirect(route('login'));
    $this->get(route('tasks.mine'))->assertRedirect(route('login'));
});
