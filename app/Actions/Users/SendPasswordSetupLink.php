<?php

namespace App\Actions\Users;

use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Throwable;

/**
 * Sends the Fortify reset link that lets a person set their first password (D27). Returns whether it was sent.
 */
class SendPasswordSetupLink
{
    public function send(User $user, User $actor): bool
    {
        Gate::forUser($actor)->authorize('update', $user);

        try {
            $status = Password::broker(config('fortify.passwords'))->sendResetLink(['email' => $user->email]);
        } catch (Throwable $exception) {
            report($exception);
            // The token was written before sending. Removing it lets an immediate resend go ahead.
            DB::table(config('auth.passwords.users.table'))->where('email', $user->email)->delete();
            $this->audit($actor, $user, 'password_setup_link_failed', ['reason' => 'mail could not be sent']);

            return false;
        }

        $sent = $status === Password::RESET_LINK_SENT;
        $this->audit($actor, $user, $sent ? 'password_setup_link_sent' : 'password_setup_link_failed', ['status' => $status]);

        return $sent;
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function audit(User $actor, User $user, string $eventType, array $details): void
    {
        AuditEvent::record($actor, $eventType, User::class, $user->id, $details);
    }
}
