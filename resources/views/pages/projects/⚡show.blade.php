<?php

use App\Actions\BudgetPeriods\BudgetPeriodInput;
use App\Actions\BudgetPeriods\EffectiveHourBudget;
use App\Actions\BudgetPeriods\SaveBudgetPeriod;
use App\Actions\Projects\SaveProject;
use App\Concerns\ReportsValidationOnForm;
use App\Enums\BudgetModel;
use App\Enums\UnusedHoursPolicy;
use App\Enums\UserRole;
use App\Models\BudgetPeriod;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')]
#[Title('Project')]
class extends Component {
    use ReportsValidationOnForm;

    #[Locked]
    public int $projectId;

    /** Project fields. Filled only for users who may edit the project. */
    public array $projectForm = [];

    /** Budget period figures keyed by period id. Filled only for users who may edit the project. */
    public array $periodForms = [];

    public function mount(int $project): void
    {
        $this->projectId = $project;
        $record = $this->record();

        if (Gate::allows('update', $record)) {
            $this->fillForms($record);
        }
    }

    /**
     * Every request re-checks edit rights, so a user who lost them loses the forms, and the stored values are never sent back.
     */
    public function hydrate(): void
    {
        if (! Gate::allows('update', $this->record())) {
            $this->projectForm = [];
            $this->periodForms = [];
        }
    }

    public function saveProject(): void
    {
        try {
            $project = app(SaveProject::class)->update($this->record(), $this->projectForm, auth()->user());
        } catch (ValidationException $exception) {
            throw $this->asFormValidation($exception, 'projectForm', $this->projectShownFields());
        }

        $this->fillForms($project);
        Flux::toast(variant: 'success', text: __('Project saved.'));
    }

    public function saveBudgetPeriod(int $periodId): void
    {
        $project = $this->record();
        $period = $project->budgetPeriods()->whereKey($periodId)->firstOrFail();
        $form = $this->periodForms[$periodId] ?? [];
        $input = BudgetPeriodInput::withoutInapplicableFields(is_array($form) ? $form : [], $project->budget_model);

        try {
            app(SaveBudgetPeriod::class)->update($period, $input, auth()->user());
        } catch (ValidationException $exception) {
            throw $this->asFormValidation($exception, "periodForms.{$periodId}", $this->periodShownFields($project, $input));
        }

        $this->fillForms($this->record());
        Flux::toast(variant: 'success', text: __('Budget period saved.'));
    }

    public function render()
    {
        $project = $this->record();
        $canSeeBhd = Gate::allows('viewBhd', $project);
        $canSeeHours = Gate::allows('viewHourBudget', $project);
        $canEdit = Gate::allows('update', $project);
        // A role that sees neither hours nor BHD gets no period rows at all (R17.4, S9).
        $canSeePeriods = $canSeeBhd || $canSeeHours || $canEdit;

        $periods = $canSeePeriods
            ? $project->budgetPeriods()
                ->visibleTo(auth()->user())
                ->orderBy('period_start')
                ->get()
                ->map(fn (BudgetPeriod $period): array => $this->periodRow($period, $canSeeBhd, $canSeeHours))
            : collect();

        return $this->view([
            'project' => $project,
            'periods' => $periods,
            'canEdit' => $canEdit,
            'canSeePeriods' => $canSeePeriods,
            'canSeeDetails' => Gate::allows('viewDetails', $project),
            'canSeeBhd' => $canSeeBhd,
            'canSeeHours' => $canSeeHours,
            'clients' => Gate::allows('viewAny', Client::class) ? Client::query()->orderBy('name')->get(['id', 'name']) : collect(),
            'accountManagers' => auth()->user()->role === UserRole::Management
                ? User::query()->whereIn('role', [UserRole::AccountManager, UserRole::Management])->orderBy('name')->get(['id', 'name'])
                : collect(),
        ]);
    }

    /**
     * @return list<string>
     */
    private function projectShownFields(): array
    {
        $fields = ['name', 'client_id', 'deadline', 'status'];

        if (auth()->user()->role === UserRole::Management) {
            $fields[] = 'account_manager_user_id';
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private function periodShownFields(Project $project, array $input): array
    {
        $fields = ['base_hours', 'value_bhd'];

        if ($project->budget_model === BudgetModel::Retainer) {
            $fields[] = 'unused_hours_policy';

            if (($input['unused_hours_policy'] ?? null) === UnusedHoursPolicy::RollOver->value) {
                array_push($fields, 'rollover_cap_hours', 'rollover_expires_on');
            }
        }

        return $fields;
    }

    /**
     * The one place a period's figures are shaped for the page. A figure the viewer may not see is left out of the array.
     *
     * @return array<string, mixed>
     */
    private function periodRow(BudgetPeriod $period, bool $canSeeBhd, bool $canSeeHours): array
    {
        $row = [
            'id' => $period->id,
            'start' => $period->period_start->toDateString(),
            'end' => $period->period_end->toDateString(),
        ];

        if ($canSeeHours) {
            $row += [
                'base_hours' => $period->base_hours,
                'effective_hours' => app(EffectiveHourBudget::class)->forPeriod($period),
                'policy' => $period->unused_hours_policy?->value,
                'cap' => $period->rollover_cap_hours,
                'expires' => $period->rollover_expires_on?->toDateString(),
            ];
        }

        if ($canSeeBhd) {
            $row['value_bhd'] = $period->value_bhd;
        }

        return $row;
    }

    /**
     * Authorizes the view on every call, so a forbidden project never reaches a component property.
     */
    private function record(): Project
    {
        $project = Project::query()->findOrFail($this->projectId);
        $this->authorize('view', $project);

        return $project;
    }

    private function fillForms(Project $project): void
    {
        $this->projectForm = [
            'name' => $project->name,
            'client_id' => (string) $project->client_id,
            'budget_model' => $project->budget_model->value,
            'deadline' => $project->deadline->toDateString(),
            'status' => $project->status->value,
            'account_manager_user_id' => (string) $project->account_manager_user_id,
        ];

        $this->periodForms = $project->budgetPeriods
            ->mapWithKeys(fn (BudgetPeriod $period): array => [$period->id => [
                'base_hours' => $period->base_hours,
                'value_bhd' => $period->value_bhd,
                'unused_hours_policy' => $period->unused_hours_policy?->value,
                'rollover_cap_hours' => $period->rollover_cap_hours,
                'rollover_expires_on' => $period->rollover_expires_on?->toDateString(),
            ]])
            ->all();
    }
}; ?>

<div>
    <div class="flex w-full flex-col gap-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <flux:heading size="xl">{{ $project->name }}</flux:heading>
                @if ($canSeeDetails)
                    <flux:text>{{ $project->client->name }} · {{ $project->accountManager->name }}</flux:text>
                @endif
            </div>
            <flux:badge>{{ ucfirst($project->status->value) }}</flux:badge>
        </div>

        @error('page')
            <flux:callout variant="danger" icon="exclamation-triangle">{{ $message }}</flux:callout>
        @enderror

        @if ($canEdit)
            <form wire:submit="saveProject" class="flex w-full max-w-2xl flex-col gap-4">
                <flux:card class="flex flex-col gap-4">
                    <flux:heading size="lg">{{ __('Details') }}</flux:heading>
                    <flux:input wire:model="projectForm.name" :label="__('Project name')" required />
                    <flux:select wire:model="projectForm.client_id" :label="__('Client')" required>
                        @foreach ($clients as $client)
                            <flux:select.option :value="$client->id">{{ $client->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:input type="date" wire:model="projectForm.deadline" :label="__('Deadline')" required />
                    <flux:select wire:model="projectForm.status" :label="__('Status')">
                        <flux:select.option value="active">{{ __('Active') }}</flux:select.option>
                        <flux:select.option value="complete">{{ __('Complete') }}</flux:select.option>
                        <flux:select.option value="archived">{{ __('Archived') }}</flux:select.option>
                    </flux:select>
                    @if (auth()->user()->role === UserRole::Management)
                        <flux:select wire:model="projectForm.account_manager_user_id" :label="__('Account manager')" required>
                            @foreach ($accountManagers as $manager)
                                <flux:select.option :value="$manager->id">{{ $manager->name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    @endif
                    <div>
                        <flux:button type="submit" variant="primary">{{ __('Save project') }}</flux:button>
                    </div>
                </flux:card>
            </form>
        @endif

        @if ($canSeePeriods)
        <flux:card class="flex flex-col gap-4">
            <flux:heading size="lg">{{ __('Budget periods') }}</flux:heading>
            {{-- shortcut: UsedHours returns zero, remove this note when step 6 counts logged hours --}}
            @if ($canSeeHours && $periods->contains('policy', 'roll_over'))
                <flux:text>{{ __('Used hours are not tracked yet. Rolled-over hours assume nothing was used, so effective hours may be too high.') }}</flux:text>
            @endif
            <div class="overflow-x-auto">
                <table class="w-full min-w-[32rem] text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 dark:border-zinc-700 text-start">
                            <th class="py-2 pe-4 text-start font-medium">{{ __('Period') }}</th>
                            @if ($canSeeHours)
                                <th class="py-2 pe-4 text-start font-medium">{{ __('Base hours') }}</th>
                                <th class="py-2 pe-4 text-start font-medium">{{ __('Effective hours') }}</th>
                                <th class="py-2 pe-4 text-start font-medium">{{ __('Unused hours') }}</th>
                            @endif
                            @if ($canSeeBhd)
                                <th class="py-2 pe-4 text-start font-medium">{{ __('BHD value') }}</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($periods as $period)
                            <tr class="border-b border-zinc-100 dark:border-zinc-800">
                                <td class="py-2 pe-4">{{ $period['start'] }} – {{ $period['end'] }}</td>
                                @if ($canSeeHours)
                                    <td class="py-2 pe-4">{{ $period['base_hours'] }}</td>
                                    <td class="py-2 pe-4">{{ $period['effective_hours'] }}</td>
                                    <td class="py-2 pe-4">
                                        @if ($period['policy'] === 'roll_over')
                                            {{ __('Rolls over') }}@if ($period['cap']) · {{ __('cap') }} {{ $period['cap'] }}@endif @if ($period['expires']) · {{ __('expires') }} {{ $period['expires'] }}@endif
                                        @elseif ($period['policy'] === 'expire')
                                            {{ __('Expires') }}
                                        @else
                                            —
                                        @endif
                                    </td>
                                @endif
                                @if ($canSeeBhd)
                                    <td class="py-2 pe-4">{{ $period['value_bhd'] ?? __('Not entered') }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </flux:card>

        @endif

        @can('viewAny', \App\Models\Task::class)
            <div class="flex w-full flex-col gap-4">
                <flux:heading size="lg">{{ __('Tasks') }}</flux:heading>
                <livewire:tasks.board :project-id="$project->id" :key="'board-'.$project->id" />
            </div>
        @endcan

        @if ($canEdit)
            @foreach ($periods as $period)
                <form wire:submit="saveBudgetPeriod({{ $period['id'] }})" class="flex w-full max-w-2xl flex-col gap-4">
                    <flux:card class="flex flex-col gap-4">
                        <flux:heading size="lg">{{ __('Edit period') }} {{ $period['start'] }} – {{ $period['end'] }}</flux:heading>
                        <flux:input type="number" step="0.01" min="0" wire:model="periodForms.{{ $period['id'] }}.base_hours" :label="__('Base hours')" :description:trailing="$project->budget_model->value === 'retainer' ? __('Hours of team work you expect for this month.') : __('Hours of team work you expect for the whole project.')" required />
                        <flux:input type="number" step="0.001" min="0" wire:model="periodForms.{{ $period['id'] }}.value_bhd" :label="__('BHD value')" :description:trailing="$project->budget_model->value === 'retainer' ? __('What the client pays for this month, in Bahraini dinars. Optional.') : __('What the client pays for the whole project, in Bahraini dinars.')" />
                        @if ($project->budget_model->value === 'retainer')
                            <flux:select wire:model.live="periodForms.{{ $period['id'] }}.unused_hours_policy" :label="__('Unused hours')">
                                <flux:select.option value="expire">{{ __('Expire at month-end') }}</flux:select.option>
                                <flux:select.option value="roll_over">{{ __('Roll over') }}</flux:select.option>
                            </flux:select>
                            @if (($periodForms[$period['id']]['unused_hours_policy'] ?? null) === 'roll_over')
                                <flux:input type="number" step="0.01" min="0" wire:model="periodForms.{{ $period['id'] }}.rollover_cap_hours" :label="__('Roll-over cap (hours, optional)')" />
                                <flux:input type="date" wire:model="periodForms.{{ $period['id'] }}.rollover_expires_on" :label="__('Roll-over expires on (optional)')" />
                            @endif
                        @endif
                        <div>
                            <flux:button type="submit" variant="primary">{{ __('Save period') }}</flux:button>
                        </div>
                    </flux:card>
                </form>
            @endforeach
        @endif
    </div>
</div>
