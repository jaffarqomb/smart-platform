<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * In-app notice to a department's Team Lead when a person leaves the department (R7.6, D14). Stored in the notifications table only.
 */
class DepartmentTransferred extends Notification
{
    /**
     * @param  list<string>  $unassignedTaskTitles
     */
    public function __construct(
        public string $personName,
        public string $fromDepartmentName,
        public ?string $toDepartmentName,
        public array $unassignedTaskTitles,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'message' => "{$this->personName} moved from {$this->fromDepartmentName} to ".($this->toDepartmentName ?? 'no department').'.',
            'person' => $this->personName,
            'from_department' => $this->fromDepartmentName,
            'to_department' => $this->toDepartmentName,
            'unassigned_tasks' => $this->unassignedTaskTitles,
        ];
    }
}
