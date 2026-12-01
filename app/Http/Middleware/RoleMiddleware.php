<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    public function handle(
        Request $request,
        Closure $next,
        ...$roles
    ): Response {
        $user = $request->user();

        if (!$user) {
            return redirect()->route('login');
        }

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

        // Never grant access if no permitted roles were supplied.
        if (empty($roles)) {
            abort(
                Response::HTTP_FORBIDDEN,
                'No permitted roles were configured for this page.'
            );
        }

        if (in_array($user->role, $roles, true)) {
            return $next($request);
        }

        abort(
            Response::HTTP_FORBIDDEN,
            'You do not have permission to access this page.'
        );
    }
}
