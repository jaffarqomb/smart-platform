<?php

use App\Enums\BudgetModel;
use App\Models\BudgetPeriod;
use App\Models\Project;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')]
#[Title('Projects')]
class extends Component {
    public function mount(): void
    {
        $this->authorize('viewAny', Project::class);
    }

    /**
     * The viewer's projects, a fixed number of queries whatever the page size. BHD is read only for projects the viewer may
     * see it on, so a forbidden value is never loaded (R17.1).
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    #[Computed]
    public function projects(): LengthAwarePaginator
    {
        $detailsVisible = $this->detailsVisible;

        $page = Project::query()
            ->visibleTo(auth()->user())
            ->when($detailsVisible, fn ($query) => $query->with(['client', 'accountManager']))
            ->orderBy('name')
            ->paginate(25);

        $bhdProjects = $page->getCollection()->filter(fn (Project $project): bool => Gate::allows('viewBhd', $project));
        $bhdIds = $bhdProjects->modelKeys();
        $bhdPeriods = $this->currentBhdPeriods($bhdProjects);
        $currentMonth = Date::now()->format('M Y');

        return $page->through(function (Project $project) use ($bhdIds, $bhdPeriods, $currentMonth, $detailsVisible): array {
            // Freelancers get the project name only (R17.5): the other columns are left out of the row.
            $row = ['id' => $project->id, 'name' => $project->name];

            if ($detailsVisible) {
                $row += [
                    'client' => $project->client->name,
                    'account_manager' => $project->accountManager->name,
                    'model' => $project->budget_model->value,
                    'deadline' => $project->deadline->toDateString(),
                    'status' => $project->status->value,
                ];
            }

            if (in_array($project->id, $bhdIds, true)) {
                $row['bhd'] = $bhdPeriods->get($project->id)?->value_bhd;

                if ($project->budget_model === BudgetModel::Retainer) {
                    $row['bhd_month'] = $currentMonth;
                }
            }

            return $row;
        });
    }

    /**
     * Whether the viewer sees client, Account Manager, model, deadline and status (section 4.1).
     */
    #[Computed]
    public function detailsVisible(): bool
    {
        return Gate::allows('viewDetails', Project::class);
    }

    /**
     * One query for the whole page. A fixed-fee project's BHD is its one period, whatever the date. A retainer's is the
     * period containing today.
     *
     * @param  Collection<int, Project>  $projects
     * @return Collection<int, BudgetPeriod>  keyed by project id
     */
    private function currentBhdPeriods(Collection $projects): Collection
    {
        $today = Date::now()->toDateString();
        $fixedFeeIds = $projects->filter(fn (Project $project): bool => $project->budget_model === BudgetModel::FixedFee)->modelKeys();
        $retainerIds = $projects->filter(fn (Project $project): bool => $project->budget_model === BudgetModel::Retainer)->modelKeys();

        return BudgetPeriod::query()
            ->where(function ($query) use ($fixedFeeIds, $retainerIds, $today): void {
                $query->whereIn('project_id', $fixedFeeIds)
                    ->orWhere(function ($query) use ($retainerIds, $today): void {
                        $query->whereIn('project_id', $retainerIds)
                            ->whereDate('period_start', '<=', $today)
                            ->whereDate('period_end', '>=', $today);
                    });
            })
            ->orderBy('period_start')
            ->get(['id', 'project_id', 'period_start', 'value_bhd'])
            ->unique('project_id')
            ->keyBy('project_id');
    }
}; ?>

<div>
    <div class="flex w-full flex-col gap-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <flux:heading size="xl">{{ __('Projects') }}</flux:heading>
            @can('create', Project::class)
                <flux:button variant="primary" :href="route('projects.create')" wire:navigate icon="plus">{{ __('New project') }}</flux:button>
            @endcan
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[40rem] text-start text-sm">
                <thead>
                    <tr class="border-b border-zinc-200 dark:border-zinc-700">
                        <th class="py-2 pe-4 text-start font-medium">{{ __('Project') }}</th>
                        @if ($this->detailsVisible)
                            <th class="py-2 pe-4 text-start font-medium">{{ __('Client') }}</th>
                            <th class="py-2 pe-4 text-start font-medium">{{ __('Account manager') }}</th>
                            <th class="py-2 pe-4 text-start font-medium">{{ __('Budget') }}</th>
                            <th class="py-2 pe-4 text-start font-medium">{{ __('Deadline') }}</th>
                            <th class="py-2 pe-4 text-start font-medium">{{ __('Status') }}</th>
                        @endif
                        @if ($this->projects->getCollection()->contains(fn (array $row): bool => array_key_exists('bhd', $row)))
                            <th class="py-2 pe-4 text-start font-medium">{{ __('BHD value') }}</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->projects as $row)
                        <tr class="border-b border-zinc-100 dark:border-zinc-800">
                            <td class="py-2 pe-4"><a class="underline" href="{{ route('projects.show', $row['id']) }}" wire:navigate>{{ $row['name'] }}</a></td>
                            @if ($this->detailsVisible)
                                <td class="py-2 pe-4">{{ $row['client'] }}</td>
                                <td class="py-2 pe-4">{{ $row['account_manager'] }}</td>
                                <td class="py-2 pe-4">{{ $row['model'] === BudgetModel::Retainer->value ? __('Monthly retainer') : __('Fixed fee') }}</td>
                                <td class="py-2 pe-4">{{ $row['deadline'] }}</td>
                                <td class="py-2 pe-4"><flux:badge size="sm">{{ ucfirst($row['status']) }}</flux:badge></td>
                            @endif
                            @if (array_key_exists('bhd', $row))
                                <td class="py-2 pe-4">
                                    {{ $row['bhd'] ?? __('Not entered') }}
                                    @if (isset($row['bhd_month']))
                                        <span class="block text-xs text-zinc-500">{{ $row['bhd_month'] }}</span>
                                    @endif
                                </td>
                            @elseif ($this->projects->getCollection()->contains(fn (array $other): bool => array_key_exists('bhd', $other)))
                                <td class="py-2 pe-4"></td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-4">{{ __('No projects yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $this->projects->links() }}
    </div>
</div>
