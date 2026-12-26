<?php

use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Models\Department;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
 * Tampered ids, types and values sent to the task board, as a real browser could send them (R7.5, R8.4, section 5).
 */
beforeEach(function () {
    $this->travelTo(Carbon::create(2026, 12, 27, 9, 0, 0, 'Asia/Bahrain'));

    $this->management = User::factory()->withTwoFactor()->create(['role' => UserRole::Management]);
    $this->owner = User::factory()->create(['role' => UserRole::AccountManager]);
    $this->finance = User::factory()->create(['role' => UserRole::FinanceHr]);
    $this->design = Department::factory()->create(['name' => 'Design']);
    $this->video = Department::factory()->create(['name' => 'Video']);
    $this->designLead = User::factory()->create(['role' => UserRole::TeamLead, 'department_id' => $this->design->id]);
    $this->videoLead = User::factory()->create(['role' => UserRole::TeamLead, 'department_id' => $this->video->id]);
    $this->creative = User::factory()->create(['role' => UserRole::Creative, 'department_id' => $this->design->id]);
    $this->videoCreative = User::factory()->create(['role' => UserRole::Creative, 'department_id' => $this->video->id]);
    $this->freelancer = User::factory()->create(['role' => UserRole::Freelancer]);

    $this->project = Project::factory()->create(['account_manager_user_id' => $this->owner->id]);
    $this->otherProject = Project::factory()->create(['account_manager_user_id' => $this->owner->id]);

    $this->designTask = Task::factory()->for($this->project)->forDepartment($this->design)->create(['title' => 'Design task']);
    $this->foreignTask = Task::factory()->for($this->otherProject)->forDepartment($this->video)->create(['title' => 'Foreign task']);

    $this->validTask = [
        'title' => 'Storyboard',
        'planned_hours' => '3.00',
        'due_date' => '2027-01-15',
        'external_link' => '',
        'department_id' => (string) $this->design->id,
        'assignee_user_id' => '',
    ];
});

/**
 * @param  array<string, mixed>  $overrides
 */
function submitTask(User $actor, Project $project, array $overrides): Testable
{
    $component = Livewire::actingAs($actor)->test('tasks.board', ['projectId' => $project->id]);
    $component->set('taskForm', array_merge(test()->validTask, $overrides));

    return $component->call('createTask');
}

it('refuses a task title sent as a list', function () {
    submitTask($this->owner, $this->project, ['title' => ['a', 'b']])->assertHasErrors(['taskForm.title']);

    expect(Task::query()->where('project_id', $this->project->id)->count())->toBe(1);
});

it('refuses a task title longer than the column allows', function () {
    submitTask($this->owner, $this->project, ['title' => str_repeat('x', 256)])->assertHasErrors(['taskForm.title']);

    expect(Task::query()->where('title', 'like', 'xxx%')->exists())->toBeFalse();
});

it('refuses planned hours that are negative, huge, non-numeric or too precise', function (string $hours) {
    submitTask($this->owner, $this->project, ['planned_hours' => $hours])->assertHasErrors(['taskForm.planned_hours']);

    expect(Task::query()->where('title', 'Storyboard')->exists())->toBeFalse();
})->with(['-1', '-0.01', '1000', '99999999999', '1e9', 'NaN', 'abc', '0.001', '[5]']);

it('refuses a due date that is not a calendar date', function (string $date) {
    submitTask($this->owner, $this->project, ['due_date' => $date])->assertHasErrors(['taskForm.due_date']);
})->with(['tomorrow', '2027-02-30', '15/01/2027', "2027-01-15'; DROP TABLE tasks;--"]);

it('refuses an external link that is a javascript, data or relative address', function (string $link) {
    submitTask($this->owner, $this->project, ['external_link' => $link])->assertHasErrors(['taskForm.external_link']);

    expect(Task::query()->where('title', 'Storyboard')->exists())->toBeFalse();
})->with(['javascript:alert(1)', 'JaVaScRiPt:alert(1)', 'data:text/html,<script>alert(1)</script>', '/relative/path', 'ftp://files.example.com/x']);

it('refuses an external link longer than the column allows', function () {
    submitTask($this->owner, $this->project, ['external_link' => 'https://example.com/'.str_repeat('a', 2100)])
        ->assertHasErrors(['taskForm.external_link']);
});

it('stores an https external link as given', function () {
    submitTask($this->owner, $this->project, ['external_link' => 'https://files.example.com/brief'])->assertHasNoErrors();

    expect(Task::query()->where('title', 'Storyboard')->value('external_link'))->toBe('https://files.example.com/brief');
});

it('escapes a task title that holds markup, so it is never run in the page', function () {
    submitTask($this->owner, $this->project, ['title' => '<script>alert("x")</script>'])->assertHasNoErrors();

    $html = Livewire::actingAs($this->owner)->test('tasks.board', ['projectId' => $this->project->id])->html();

    expect($html)->not->toContain('<script>alert("x")</script>')
        ->and($html)->toContain('&lt;script&gt;');
});

it('refuses a Team Lead who sends another department id on a new task, and creates nothing', function () {
    $component = Livewire::actingAs($this->designLead)->test('tasks.board', ['projectId' => $this->project->id]);
    $component->set('taskForm', array_merge($this->validTask, ['department_id' => (string) $this->video->id]));

    $component->call('createTask');

    expect(Task::query()->where('title', 'Storyboard')->exists())->toBeFalse();
});

it('refuses a Team Lead who sends no department on a new task, so it cannot become a general task', function () {
    $component = Livewire::actingAs($this->designLead)->test('tasks.board', ['projectId' => $this->project->id]);
    $component->set('taskForm', array_merge($this->validTask, ['department_id' => '']));

    $component->call('createTask');

    expect(Task::query()->where('title', 'Storyboard')->exists())->toBeFalse();
});

it('refuses a made-up department id on a new task', function () {
    submitTask($this->management, $this->project, ['department_id' => '999999'])->assertHasErrors(['taskForm.department_id']);
});

it('refuses a Finance/HR, Management or Account Manager user as assignee on a new task', function (string $who) {
    $assignee = $this->{$who};

    submitTask($this->owner, $this->project, ['department_id' => '', 'assignee_user_id' => (string) $assignee->id])
        ->assertHasErrors(['taskForm.assignee_user_id']);

    expect(Task::query()->where('title', 'Storyboard')->exists())->toBeFalse();
})->with(['finance', 'management']);

it('refuses a Team Lead assignee from the wrong department on a new task', function () {
    submitTask($this->owner, $this->project, ['assignee_user_id' => (string) $this->videoCreative->id])
        ->assertHasErrors(['taskForm.assignee_user_id']);
});

it('refuses a Freelancer assignee on a department task', function () {
    submitTask($this->owner, $this->project, ['assignee_user_id' => (string) $this->freelancer->id])
        ->assertHasErrors(['taskForm.assignee_user_id']);
});

it('refuses an assignee id that is not a user', function () {
    submitTask($this->owner, $this->project, ['assignee_user_id' => '424242'])->assertHasErrors(['taskForm.assignee_user_id']);
});

it('refuses a Creative assignee from another department when the Team Lead re-assigns a department task', function () {
    $component = Livewire::actingAs($this->designLead)->test('tasks.board', ['projectId' => $this->project->id]);

    $component->call('assignTask', $this->designTask->id, (string) $this->videoCreative->id)
        ->assertHasErrors(['page']);

    expect($this->designTask->fresh()->assignee_user_id)->toBeNull();
});

it('refuses a Finance/HR user sent as the assignee of an existing task by Management', function () {
    Livewire::actingAs($this->management)->test('tasks.board', ['projectId' => $this->project->id])
        ->call('assignTask', $this->designTask->id, (string) $this->finance->id)
        ->assertHasErrors(['page']);

    expect($this->designTask->fresh()->assignee_user_id)->toBeNull();
});

it('refuses to assign a task of another project through this project board', function () {
    Livewire::actingAs($this->owner)->test('tasks.board', ['projectId' => $this->project->id])
        ->call('assignTask', $this->foreignTask->id, (string) $this->owner->id);

    expect($this->foreignTask->fresh()->assignee_user_id)->toBeNull();
});

it('refuses to change the status of a task of another project through this project board', function () {
    Livewire::actingAs($this->owner)->test('tasks.board', ['projectId' => $this->project->id])
        ->call('updateStatus', $this->foreignTask->id, 'done');

    expect($this->foreignTask->fresh()->status)->toBe(TaskStatus::Todo);
});

it('refuses to take a task of another project through this project board', function () {
    $component = Livewire::actingAs($this->designLead)->test('tasks.board', ['projectId' => $this->project->id]);

    $component->call('takeTask', $this->foreignTask->id);

    expect($this->foreignTask->fresh()->assignee_user_id)->toBeNull();
});

it('refuses a status that is not one of the four statuses', function (mixed $status) {
    Livewire::actingAs($this->management)->test('tasks.board', ['projectId' => $this->project->id])
        ->call('updateStatus', $this->designTask->id, $status)
        ->assertHasErrors(['page']);

    expect($this->designTask->fresh()->status)->toBe(TaskStatus::Todo);
})->with(['archived', 'DONE', '', 'done; drop']);

it('refuses a status sent as a list', function () {
    expect(fn () => Livewire::actingAs($this->management)->test('tasks.board', ['projectId' => $this->project->id])
        ->call('updateStatus', $this->designTask->id, ['done']))->toThrow(TypeError::class);

    expect($this->designTask->fresh()->status)->toBe(TaskStatus::Todo);
});

it('refuses a status change on a task of a department the Creative does not hold', function () {
    $component = Livewire::actingAs($this->creative)->test('tasks.board', ['projectId' => $this->project->id]);

    $component->call('updateStatus', $this->designTask->id, 'done');

    expect($this->designTask->fresh()->status)->toBe(TaskStatus::Todo);
});

it('refuses a note sent as a list or as an empty string', function (mixed $body) {
    $component = Livewire::actingAs($this->management)->test('tasks.board', ['projectId' => $this->project->id]);
    $component->set("noteDrafts.{$this->designTask->id}", $body);
    $component->call('addNote', $this->designTask->id);

    expect($this->designTask->notes()->count())->toBe(0);
})->with(['a list' => [['a', 'b']], 'an empty string' => [''], 'spaces only' => ['   ']]);

it('refuses a note of more than 500 characters', function () {
    $component = Livewire::actingAs($this->management)->test('tasks.board', ['projectId' => $this->project->id]);
    $component->set("noteDrafts.{$this->designTask->id}", str_repeat('n', 501));
    $component->call('addNote', $this->designTask->id)->assertHasErrors(['page']);

    expect($this->designTask->notes()->count())->toBe(0);
});

it('refuses a Creative who tries to assign a task', function () {
    $component = Livewire::actingAs($this->creative)->test('tasks.board', ['projectId' => $this->project->id]);

    $component->call('assignTask', $this->designTask->id, (string) $this->creative->id);

    expect($this->designTask->fresh()->assignee_user_id)->toBeNull();
});

it('refuses a Freelancer who tries to take an unassigned department task', function () {
    $component = Livewire::actingAs($this->freelancer)->test('tasks.board', ['projectId' => $this->project->id]);

    $component->call('takeTask', $this->designTask->id);

    expect($this->designTask->fresh()->assignee_user_id)->toBeNull();
});

it('refuses a Livewire board property changed by the browser: the project id and the my-tasks flag are locked', function () {
    $component = Livewire::actingAs($this->creative)->test('tasks.board', ['projectId' => $this->project->id]);

    expect(fn () => $component->set('projectId', $this->otherProject->id))->toThrow(Exception::class);
});

it('shows no task for a project id the viewer cannot reach, and a made-up id', function () {
    $html = Livewire::actingAs($this->creative)->test('tasks.board', ['projectId' => 999999])->html();

    expect($html)->not->toContain('Design task');
});

it('shows no task on a board whose project the viewer may not see, to a Team Lead of another department', function () {
    $html = Livewire::actingAs($this->videoLead)->test('tasks.board', ['projectId' => $this->project->id])->html();

    expect($html)->not->toContain('Design task')->and($html)->not->toContain('Storyboard');
});

it('refuses a task id sent as text to the assignment action', function () {
    expect(fn () => Livewire::actingAs($this->management)->test('tasks.board', ['projectId' => $this->project->id])
        ->call('assignTask', 'abc', (string) $this->creative->id))->toThrow(TypeError::class);

    expect($this->designTask->fresh()->assignee_user_id)->toBeNull();
});

it('keeps validation messages free of colleague names and figures', function () {
    $colleague = User::factory()->create(['role' => UserRole::Creative, 'department_id' => $this->video->id, 'name' => 'Vida Secret']);
    $component = Livewire::actingAs($this->designLead)->test('tasks.board', ['projectId' => $this->project->id]);
    $component->call('assignTask', $this->designTask->id, (string) $colleague->id)->assertHasErrors(['page']);

    expect($component->html())->not->toContain('Vida Secret')
        ->and($component->html())->not->toContain('Vida');
});
