<?php

use Illuminate\Notifications\DatabaseNotification;
use Livewire\Attributes\Computed;
use Livewire\Component;

/*
 * The viewer's own unread in-app notices (D14). Reads and mark-as-read go through the viewer's own notifications only.
 */
new class extends Component {
    /**
     * @return list<array{id: string, message: string, unassigned_tasks: list<string>, when: string}>
     */
    #[Computed]
    public function notices(): array
    {
        return auth()->user()
            ->unreadNotifications()
            ->latest()
            ->limit(20)
            ->get()
            ->map(fn (DatabaseNotification $notification): array => [
                'id' => $notification->id,
                'message' => (string) ($notification->data['message'] ?? ''),
                'unassigned_tasks' => array_values((array) ($notification->data['unassigned_tasks'] ?? [])),
                'when' => $notification->created_at->format('j M Y H:i'),
            ])
            ->all();
    }

    public function markRead(string $id): void
    {
        auth()->user()->unreadNotifications()->whereKey($id)->first()?->markAsRead();

        unset($this->notices);
    }
}; ?>

<div>
@if (count($this->notices) > 0)
    <flux:card class="flex flex-col gap-3">
        <flux:heading size="lg">{{ __('Notices') }}</flux:heading>
        @foreach ($this->notices as $notice)
            <div class="flex flex-col gap-1 border-b border-zinc-100 pb-3 dark:border-zinc-800" wire:key="notice-{{ $notice['id'] }}">
                <flux:text>{{ $notice['message'] }}</flux:text>
                @if (count($notice['unassigned_tasks']) > 0)
                    <flux:text size="sm">{{ __('Unassigned tasks') }}: {{ implode(', ', $notice['unassigned_tasks']) }}</flux:text>
                @endif
                <flux:text size="sm" class="text-zinc-500">{{ $notice['when'] }}</flux:text>
                <div>
                    <flux:button size="sm" wire:click="markRead('{{ $notice['id'] }}')">{{ __('Mark as read') }}</flux:button>
                </div>
            </div>
        @endforeach
    </flux:card>
@endif
</div>
