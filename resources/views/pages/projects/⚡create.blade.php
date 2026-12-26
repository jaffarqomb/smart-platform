<?php

use App\Actions\BudgetPeriods\BudgetPeriodInput;
use App\Actions\Projects\SaveProject;
use App\Concerns\ReportsValidationOnForm;
use App\Enums\BudgetModel;
use App\Enums\UnusedHoursPolicy;
use App\Enums\UserRole;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')]
#[Title('New project')]
class extends Component {
    use ReportsValidationOnForm;

    /** @var array<string, string> */
    public array $form = [];

    public function mount(): void
    {
        $this->authorize('create', Project::class);

        $viewer = auth()->user();
        $this->form = [
            'client_id' => '',
            'name' => '',
            'budget_model' => BudgetModel::FixedFee->value,
            'deadline' => '',
            'base_hours' => '',
            'value_bhd' => '',
            'unused_hours_policy' => UnusedHoursPolicy::Expire->value,
            'rollover_cap_hours' => '',
            'rollover_expires_on' => '',
            // Only Management chooses; an Account Manager becomes the account manager of what they create.
            'account_manager_user_id' => $viewer->role === UserRole::Management ? '' : (string) $viewer->id,
        ];
    }

    #[Computed]
    public function clients(): array
    {
        return Gate::allows('viewAny', Client::class) ? Client::query()->orderBy('name')->get(['id', 'name'])->all() : [];
    }

    /**
     * @return array<int, User>
     */
    #[Computed]
    public function accountManagers(): array
    {
        if (auth()->user()->role !== UserRole::Management) {
            return [];
        }

        return User::query()
            ->whereIn('role', [UserRole::AccountManager, UserRole::Management])
            ->orderBy('name')
            ->get(['id', 'name'])
            ->all();
    }

    public function save(): void
    {
        $chosenModel = $this->form['budget_model'] ?? null;
        $budgetModel = is_string($chosenModel) ? BudgetModel::tryFrom($chosenModel) : null;
        $input = $budgetModel === null ? $this->form : BudgetPeriodInput::withoutInapplicableFields($this->form, $budgetModel);

        try {
            $project = app(SaveProject::class)->create($input, auth()->user());
        } catch (ValidationException $exception) {
            throw $this->asFormValidation($exception, 'form', $this->shownFields());
        }

        $this->redirectRoute('projects.show', ['project' => $project->id], navigate: true);
    }

    /**
     * The fields this page renders for the current choices. Any other message is shown page-wide.
     *
     * @return list<string>
     */
    private function shownFields(): array
    {
        $fields = ['client_id', 'name', 'budget_model', 'deadline', 'base_hours', 'value_bhd'];

        if (auth()->user()->role === UserRole::Management) {
            $fields[] = 'account_manager_user_id';
        }

        if (($this->form['budget_model'] ?? null) === BudgetModel::Retainer->value) {
            $fields[] = 'unused_hours_policy';

            if (($this->form['unused_hours_policy'] ?? null) === UnusedHoursPolicy::RollOver->value) {
                array_push($fields, 'rollover_cap_hours', 'rollover_expires_on');
            }
        }

        return $fields;
    }
}; ?>

<div>
    <form wire:submit="save" class="flex w-full max-w-2xl flex-col gap-6">
        <flux:heading size="xl">{{ __('New project') }}</flux:heading>

        @error('page')
            <flux:callout variant="danger" icon="exclamation-triangle">{{ $message }}</flux:callout>
        @enderror

        <flux:card class="flex flex-col gap-4">
            <flux:heading size="lg">{{ __('Project') }}</flux:heading>
            @if ($this->clients === [])
                <flux:callout variant="warning" icon="exclamation-triangle">
                    <flux:callout.text>
                        {{ __('No clients yet.') }}
                        @can('create', Client::class)
                            <flux:callout.link :href="route('filament.admin.resources.clients.create')">{{ __('Add a client first') }}</flux:callout.link>
                        @else
                            {{ __('Ask Management to add a client.') }}
                        @endcan
                    </flux:callout.text>
                </flux:callout>
            @endif
            <flux:select wire:model="form.client_id" :label="__('Client')" required>
                <flux:select.option value="">{{ __('Choose a client') }}</flux:select.option>
                @foreach ($this->clients as $client)
                    <flux:select.option :value="$client->id">{{ $client->name }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model="form.name" :label="__('Project name')" required />
            <flux:select wire:model.live="form.budget_model" :label="__('Budget model')">
                <flux:select.option value="fixed_fee">{{ __('Fixed fee') }}</flux:select.option>
                <flux:select.option value="retainer">{{ __('Monthly retainer') }}</flux:select.option>
            </flux:select>
            <flux:input type="date" wire:model="form.deadline" :label="__('Deadline')" required />
            @if (auth()->user()->role === UserRole::Management)
                <flux:select wire:model="form.account_manager_user_id" :label="__('Account manager')" required>
                    <flux:select.option value="">{{ __('Choose a person') }}</flux:select.option>
                    @foreach ($this->accountManagers as $manager)
                        <flux:select.option :value="$manager->id">{{ $manager->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
        </flux:card>

        <flux:card class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $form['budget_model'] === 'retainer' ? __('First month') : __('Budget') }}</flux:heading>
            <flux:input type="number" step="0.01" min="0" wire:model="form.base_hours" :label="__('Planned hours')" :description:trailing="$form['budget_model'] === 'retainer' ? __('Hours of team work you expect for this month.') : __('Hours of team work you expect for the whole project.')" required />
            <flux:input type="number" step="0.001" min="0" wire:model="form.value_bhd" :label="__('BHD value')" :description:trailing="$form['budget_model'] === 'retainer' ? __('What the client pays for this month, in Bahraini dinars. Optional.') : __('What the client pays for the whole project, in Bahraini dinars.')" :required="$form['budget_model'] === 'fixed_fee'" />
            @if ($form['budget_model'] === 'retainer')
                <flux:select wire:model.live="form.unused_hours_policy" :label="__('Unused hours')">
                    <flux:select.option value="expire">{{ __('Expire at month-end') }}</flux:select.option>
                    <flux:select.option value="roll_over">{{ __('Roll over') }}</flux:select.option>
                </flux:select>
                @if ($form['unused_hours_policy'] === 'roll_over')
                    <flux:input type="number" step="0.01" min="0" wire:model="form.rollover_cap_hours" :label="__('Roll-over cap (hours, optional)')" />
                    <flux:input type="date" wire:model="form.rollover_expires_on" :label="__('Roll-over expires on (optional)')" />
                @endif
            @endif
        </flux:card>

        <div>
            <flux:button type="submit" variant="primary">{{ __('Create project') }}</flux:button>
        </div>
    </form>
</div>
