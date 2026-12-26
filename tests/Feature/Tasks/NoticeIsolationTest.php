<?php

use App\Actions\Users\SaveUser;
use App\Enums\UserRole;
use App\Models\Department;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\DepartmentTransferred;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;

/*
 * In-app notices (D14, R7.6): a person reads and marks read only their own notices.
 */
beforeEach(function () {
    $this->travelTo(Carbon::create(2026, 12, 27, 9, 0, 0, 'Asia/Bahrain'));

    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->owner = User::factory()->create(['role' => UserRole::AccountManager]);
    $this->design = Department::factory()->create(['name' => 'Design']);
    $this->video = Department::factory()->create(['name' => 'Video']);
    $this->designLead = User::factory()->create(['role' => UserRole::TeamLead, 'department_id' => $this->design->id, 'name' => 'Omar Lead']);
    $this->design->forceFill(['team_lead_user_id' => $this->designLead->id])->save();
    $this->videoLead = User::factory()->create(['role' => UserRole::TeamLead, 'department_id' => $this->video->id, 'name' => 'Vera Videolead']);
    $this->video->forceFill(['team_lead_user_id' => $this->videoLead->id])->save();
    $this->creative = User::factory()->create(['role' => UserRole::Creative, 'department_id' => $this->design->id, 'name' => 'Sara Creative']);
    $this->colleague = User::factory()->create(['role' => UserRole::Creative, 'department_id' => $this->design->id]);
    $this->freelancer = User::factory()->create(['role' => UserRole::Freelancer]);
    $project = Project::factory()->create(['account_manager_user_id' => $this->owner->id]);
    Task::factory()->for($project)->forDepartment($this->design)->assignedTo($this->creative)->create(['title' => 'Logo sketches']);

    app(SaveUser::class)->update($this->creative, [
        'name' => $this->creative->name,
        'email' => $this->creative->email,
        'role' => UserRole::Creative->value,
        'department_id' => $this->video->id,
        'is_full_time' => false,
    ], $this->management);

    $this->notice = $this->designLead->notifications()->sole();
});

it('shows the transfer notice on the dashboard only to the old Team Lead', function () {
    $this->actingAs($this->designLead)->get(route('dashboard'))->assertOk()->assertSee('Sara Creative moved from Design to Video.');
    $this->actingAs($this->videoLead)->get(route('dashboard'))->assertOk()->assertDontSee('Sara Creative moved from Design to Video.');
    $this->actingAs($this->creative)->get(route('dashboard'))->assertOk()->assertDontSee('Sara Creative moved from Design to Video.');
});

it('does not let another Team Lead mark the notice read', function () {
    Livewire::actingAs($this->videoLead)->test('notices.inbox')->call('markRead', $this->notice->id);

    expect($this->notice->fresh()->read_at)->toBeNull();
});

it('does not let a Creative or Freelancer mark or read the notice', function (string $who) {
    Livewire::actingAs($this->{$who})->test('notices.inbox')
        ->assertDontSee('Sara Creative moved from Design to Video.')
        ->call('markRead', $this->notice->id);

    expect($this->notice->fresh()->read_at)->toBeNull();
})->with(['creative', 'colleague', 'freelancer']);

it('lets the old Team Lead mark their own notice read, and it leaves their list', function () {
    $component = Livewire::actingAs($this->designLead)->test('notices.inbox');
    $component->assertSee('Sara Creative moved from Design to Video.');

    $component->call('markRead', $this->notice->id);

    expect($this->notice->fresh()->read_at)->not->toBeNull()
        ->and($component->html())->not->toContain('Sara Creative moved from Design to Video.');
});

it('ignores a notice id that is not the viewer own, without an error', function () {
    $otherNotice = $this->videoLead->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => DepartmentTransferred::class,
        'data' => ['message' => 'Private video notice'],
    ]);

    Livewire::actingAs($this->designLead)->test('notices.inbox')->call('markRead', $otherNotice->id);

    expect($otherNotice->fresh()->read_at)->toBeNull();
});

it('ignores a malformed notice id sent by the browser', function () {
    Livewire::actingAs($this->designLead)->test('notices.inbox')->call('markRead', "x') OR 1=1 --")
        ->assertOk();

    expect($this->notice->fresh()->read_at)->toBeNull();
});

it('escapes the name in a transfer notice so markup from a name is never run', function () {
    $bad = User::factory()->create(['role' => UserRole::Creative, 'department_id' => $this->design->id, 'name' => '<img src=x onerror=alert(1)>']);

    app(SaveUser::class)->update($bad, [
        'name' => $bad->name,
        'email' => $bad->email,
        'role' => UserRole::Creative->value,
        'department_id' => $this->video->id,
        'is_full_time' => false,
    ], $this->management);

    $html = Livewire::actingAs($this->designLead)->test('notices.inbox')->html();

    expect($html)->not->toContain('<img src=x onerror=alert(1)>')->and($html)->toContain('&lt;img');
});
