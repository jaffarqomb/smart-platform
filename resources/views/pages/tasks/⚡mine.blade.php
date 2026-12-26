<?php

use App\Models\Task;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
 * Creatives and Freelancers see the tasks assigned to them, with their planned hours and notes (S14, R7.4).
 */
new #[Layout('layouts::app')]
#[Title('My tasks')]
class extends Component {
    public function mount(): void
    {
        $this->authorize('viewAny', Task::class);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <flux:heading size="xl">{{ __('My tasks') }}</flux:heading>

    <livewire:tasks.board :mine="true" />
</div>
