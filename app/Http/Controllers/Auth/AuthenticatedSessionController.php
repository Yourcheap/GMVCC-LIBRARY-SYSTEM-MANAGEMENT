<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login page.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Authenticate the user and redirect by role.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => [
                'required',
                'string',
                'email',
            ],
            'password' => [
                'required',
                'string',
            ],
        ]);

        $email = trim($validated['email']);
        $password = $validated['password'];

        $user = User::query()
            ->where('email', $email)
            ->first();

        if (
            !$user ||
            !$user->isActive() ||
            empty($user->password_hash) ||
            !Hash::check($password, $user->password_hash)
        ) {
            throw ValidationException::withMessages([
                'email' => 'The provided credentials do not match our records.',
            ]);
        }

        Auth::guard('web')->login(
            $user,
            $request->boolean('remember')
        );

        $request->session()->regenerate();

        $user->forceFill([
            'last_login' => now(),
        ])->save();

        /*
         * Send each account to its own portal.
         */
        $dashboardRoute = match (
            strtolower(trim((string) $user->role))
        ) {
            'admin' => 'dashboard',
            'librarian' => 'dashboard',
            'assistant' => 'assistant.dashboard',
            'student' => 'student.dashboard',
            'teacher' => 'teacher.dashboard',
            default => null,
        };

        if (!$dashboardRoute) {
            Auth::guard('web')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort(403, 'Your account role is not authorized.');
        }

        /*
         * Avoid redirecting users to a page intended for another
         * portal. The selected dashboard is the default destination.
         */
        return redirect()->route($dashboardRoute);
    }

    /**
     * Log out the current user.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
