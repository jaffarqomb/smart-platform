<?php

use App\Models\Project;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
 * The task board for one project (S13). Access is the project's view rule, then the board's own task rule.
 */
new #[Layout('layouts::app')]
#[Title('Tasks')]
class extends Component {
    #[Locked]
    public int $projectId;

    public function mount(int $project): void
    {
        $this->projectId = $project;
        $this->record();
    }

    private function record(): Project
    {
        $project = Project::query()->findOrFail($this->projectId);
        $this->authorize('view', $project);

        return $project;
    }

    public function render()
    {
        return $this->view(['project' => $this->record()]);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <div>
        <flux:heading size="xl">{{ $project->name }}</flux:heading>
        <flux:text>{{ __('Tasks') }}</flux:text>
    </div>

    <livewire:tasks.board :project-id="$projectId" :key="'board-'.$projectId" />
</div>
