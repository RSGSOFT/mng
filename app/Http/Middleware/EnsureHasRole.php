<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Default role of a new person: an employee without any role yet may open only the instructions
 * page (and sign out). Every other staff page leads there; it ends as soon as the administrator
 * gives a role.
 */
class EnsureHasRole
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->awaitsRole() || $request->routeIs('guide', 'logout')) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
            abort(403, __('users.awaits_role'));
        }

        return redirect()->route('guide');
    }
}
