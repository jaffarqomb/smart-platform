<?php

namespace App\Actions\Clients;

use App\Models\AuditEvent;
use App\Models\Client;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Creates and renames clients (R4.1). Management only.
 */
class SaveClient
{
    public function create(string $name, User $actor): Client
    {
        Gate::forUser($actor)->authorize('create', Client::class);
        $validated = $this->validatedName(['name' => $name], null);

        return DB::transaction(function () use ($validated, $actor): Client {
            $client = Client::query()->create(['name' => $validated['name']]);

            AuditEvent::record($actor, 'client_created', Client::class, $client->id, ['name' => $client->name]);

            return $client;
        });
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function update(Client $client, array $input, User $actor): Client
    {
        Gate::forUser($actor)->authorize('update', $client);
        $validated = $this->validatedName($input, $client);

        return DB::transaction(function () use ($client, $validated, $actor): Client {
            $stored = Client::query()->whereKey($client->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('update', $stored);
            $before = $stored->name;

            $stored->forceFill(['name' => $validated['name']])->save();

            if ($before !== $stored->name) {
                AuditEvent::record($actor, 'client_updated', Client::class, $stored->id, [
                    'changes' => ['name' => ['from' => $before, 'to' => $stored->name]],
                ]);
            }

            return $stored;
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{name: string}
     */
    private function validatedName(array $input, ?Client $existing): array
    {
        return Validator::make($input, [
            'name' => ['required', 'string', 'max:255', Rule::unique('clients', 'name')->ignore($existing?->id)],
        ])->validate();
    }
}
