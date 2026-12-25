<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Management must have confirmed two-factor authentication before reaching the application (R1.5, D16).
 * Attached to the daily routes and the admin panel only; the security page and Fortify's two-factor routes are not covered.
 */
class RequireManagementTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        // Read through the guard: Livewire's re-applied request is a copy that does not carry the user resolver.
        $user = auth()->user();

        if ($user?->role !== UserRole::Management || $user->hasEnabledTwoFactorAuthentication()) {
            return $next($request);
        }

        // Livewire requests cannot follow a redirect to an HTML page, so they are refused instead.
        if ($request->hasHeader('X-Livewire')) {
            abort(403);
        }

        return redirect()->route('security.edit');
    }
}
