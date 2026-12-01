<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckUserActive
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {
        $user = $request->user();

        // Allow guests to access login and public pages.
        if (!$user) {
            return $next($request);
        }

        // The database uses the "status" column, not "is_active".
        if (!$user->isActive()) {
            Auth::logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('login')
                ->withErrors([
                    'login' => 'Your account is inactive. Please contact the library administrator.',
                ]);
        }

        return $next($request);
    }
}
