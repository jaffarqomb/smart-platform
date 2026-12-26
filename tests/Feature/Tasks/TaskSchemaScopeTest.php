<?php

use App\Enums\UserRole;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

/*
 * R20 (no pay, cost or margin in the schema), A6 (no file storage, an external link only) and R7.1 (a task needs a due date).
 */
it('holds no pay, cost, margin or file column on the task tables (R20.1, A6)', function () {
    $columns = array_merge(
        Schema::getColumnListing('tasks'),
        Schema::getColumnListing('task_notes'),
    );

    foreach (['rate', 'cost', 'margin', 'toil', 'bonus', 'commission', 'allowance', 'pay', 'file', 'attachment', 'path', 'disk'] as $word) {
        expect(array_filter($columns, fn (string $column): bool => str_contains($column, $word)))->toBe([], "column containing {$word}");
    }

    expect(Schema::hasTable('task_attachments'))->toBeFalse()
        ->and(Schema::hasTable('files'))->toBeFalse();
});

it('refuses a task without a due date', function () {
    $owner = User::factory()->create(['role' => UserRole::AccountManager]);
    $project = Project::factory()->create(['account_manager_user_id' => $owner->id]);

    Livewire::actingAs($owner)->test('tasks.board', ['projectId' => $project->id])
        ->set('taskForm', ['title' => 'No date', 'planned_hours' => '2', 'due_date' => '', 'external_link' => '', 'department_id' => '', 'assignee_user_id' => ''])
        ->call('createTask')
        ->assertHasErrors(['taskForm.due_date']);

    expect(Task::query()->where('title', 'No date')->exists())->toBeFalse();
});
