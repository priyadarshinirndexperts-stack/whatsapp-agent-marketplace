<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    /**
     * Redirect users signing in with a temporary password to update it first.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if ($user !== null
            && (bool) $user->must_change_password
            && ! $request->routeIs('profile.index', 'settings.index', 'logout')) {
            return redirect()->route('profile.index');
        }

        return $next($request);
    }
}
