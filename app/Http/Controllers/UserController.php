<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    private const ROLES = [
        'admin',
        'librarian',
        'assistant',
        'teacher',
        'student',
    ];

    /**
     * Only administrators and librarians may manage accounts.
     */
    private function requireStaff(): void
    {
        abort_unless(
            Auth::check()
                && in_array(
                    strtolower((string) Auth::user()->role),
                    ['admin', 'librarian'],
                    true
                ),
            403,
            'You are not authorized to manage user accounts.'
        );
    }

    /**
     * Display user accounts, filters, and summary counts.
     */
    public function index(Request $request): View
    {
        $this->requireStaff();

        $query = User::query()->with('student');

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));

            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('student_id', 'like', "%{$search}%")
                    ->orWhere('employee_number', 'like', "%{$search}%")
                    ->orWhere('contact_number', 'like', "%{$search}%");
            });
        }

        $role = (string) $request->input('role', '');

        if ($role !== '' && in_array($role, self::ROLES, true)) {
            $query->where('role', $role);
        }

        $status = (string) $request->input('status', '');

        if ($status !== '' && in_array($status, ['active', 'inactive'], true)) {
            $query->where('status', $status);
        }

        $users = $query
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        // Counts are based on all accounts, not only the current page.
        $totalUsers = User::count();

        $roleCounts = User::query()
            ->select('role', DB::raw('COUNT(*) as total'))
            ->groupBy('role')
            ->pluck('total', 'role');

        return view('users.index', compact(
            'users',
            'roleCounts',
            'totalUsers'
        ));
    }

    /**
     * Show the create-user form.
     */
    public function create(): View
    {
        $this->requireStaff();

        return view('users.create');
    }

    /**
     * Create a user account.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->requireStaff();

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => [
                'required',
                'email',
                'max:150',
                Rule::unique('users', 'email'),
            ],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', Rule::in(self::ROLES)],
            'student_id' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('users', 'student_id'),
            ],
            'employee_number' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('users', 'employee_number'),
            ],
            'contact_number' => ['nullable', 'string', 'max:50'],
            'year_level' => ['nullable', 'string', 'max:50'],
            'course' => ['nullable', 'string', 'max:100'],
            'avatar' => ['nullable', 'image', 'max:2048'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        if (
            $validated['role'] === 'student'
            && empty($validated['student_id'])
        ) {
            return back()
                ->withInput()
                ->withErrors([
                    'student_id' => 'A student ID is required for student accounts.',
                ]);
        }

        $avatar = null;

        if ($request->hasFile('avatar')) {
            $avatar = $request->file('avatar')->store('avatars', 'public');
        }

        try {
            $user = User::create([
                'first_name' => trim($validated['first_name']),
                'last_name' => trim($validated['last_name']),
                'email' => $validated['email'],
                'password_hash' => Hash::make($validated['password']),
                'role' => $validated['role'],
                'student_id' => $validated['role'] === 'student'
                    ? ($validated['student_id'] ?? null)
                    : null,
                'employee_number' => $validated['employee_number'] ?? null,
                'contact_number' => $validated['contact_number'] ?? null,
                'year_level' => $validated['role'] === 'student'
                    ? ($validated['year_level'] ?? null)
                    : null,
                'course' => $validated['role'] === 'student'
                    ? ($validated['course'] ?? null)
                    : null,
                'avatar' => $avatar,
                'status' => $validated['status'],
            ]);
        } catch (\Throwable $exception) {
            if ($avatar) {
                Storage::disk('public')->delete($avatar);
            }

            throw $exception;
        }

        return redirect()
            ->route('users.show', $user)
            ->with('success', 'User account created successfully.');
    }

    /**
     * Display account details.
     */
    public function show(User $user): View
    {
        $this->requireStaff();

        $user->load('student');

        return view('users.show', compact('user'));
    }

    /**
     * Show the edit-user form.
     */
    public function edit(User $user): View
    {
        $this->requireStaff();

        return view('users.edit', compact('user'));
    }

    /**
     * Update an account.
     */
    public function update(Request $request, User $user): RedirectResponse
    {
        $this->requireStaff();

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => [
                'required',
                'email',
                'max:150',
                Rule::unique('users', 'email')->ignore($user->user_id, 'user_id'),
            ],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            'role' => ['required', Rule::in(self::ROLES)],
            'student_id' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('users', 'student_id')->ignore($user->user_id, 'user_id'),
            ],
            'employee_number' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('users', 'employee_number')->ignore($user->user_id, 'user_id'),
            ],
            'contact_number' => ['nullable', 'string', 'max:50'],
            'year_level' => ['nullable', 'string', 'max:50'],
            'course' => ['nullable', 'string', 'max:100'],
            'avatar' => ['nullable', 'image', 'max:2048'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $isOwnAccount = (int) $user->user_id === (int) Auth::id();

        if (
            $isOwnAccount
            && strtolower((string) $user->role) === 'admin'
            && (
                $validated['role'] !== 'admin'
                || $validated['status'] !== 'active'
            )
        ) {
            return back()
                ->withInput()
                ->withErrors([
                    'role' => 'You cannot remove your own administrator role or deactivate your own account.',
                ]);
        }

        if (
            strtolower((string) $user->role) === 'admin'
            && (
                $validated['role'] !== 'admin'
                || $validated['status'] !== 'active'
            )
            && User::where('role', 'admin')
                ->where('status', 'active')
                ->count() <= 1
        ) {
            return back()
                ->withInput()
                ->withErrors([
                    'role' => 'The last active administrator must remain active.',
                ]);
        }

        if (
            $validated['role'] === 'student'
            && empty($validated['student_id'])
        ) {
            return back()
                ->withInput()
                ->withErrors([
                    'student_id' => 'A student ID is required for student accounts.',
                ]);
        }

        $user->first_name = trim($validated['first_name']);
        $user->last_name = trim($validated['last_name']);
        $user->email = $validated['email'];
        $user->role = $validated['role'];

        $user->student_id = $validated['role'] === 'student'
            ? ($validated['student_id'] ?? null)
            : null;

        $user->employee_number = $validated['employee_number'] ?? null;
        $user->contact_number = $validated['contact_number'] ?? null;

        $user->year_level = $validated['role'] === 'student'
            ? ($validated['year_level'] ?? null)
            : null;

        $user->course = $validated['role'] === 'student'
            ? ($validated['course'] ?? null)
            : null;

        $user->status = $validated['status'];

        if (!empty($validated['password'])) {
            $user->password_hash = Hash::make($validated['password']);
        }

        if ($request->hasFile('avatar')) {
            $oldAvatar = $user->avatar;

            $newAvatar = $request->file('avatar')->store('avatars', 'public');

            $user->avatar = $newAvatar;

            if ($oldAvatar && $oldAvatar !== 'default-avatar.png') {
                Storage::disk('public')->delete($oldAvatar);
            }
        }

        $user->save();

        return redirect()
            ->route('users.show', $user)
            ->with('success', 'User account updated successfully.');
    }

    /**
     * Delete an account when it is safe to do so.
     */
    public function destroy(User $user): RedirectResponse
    {
        $this->requireStaff();

        if ((int) $user->user_id === (int) Auth::id()) {
            return back()->withErrors([
                'user' => 'You cannot delete your own account.',
            ]);
        }

        if (
            strtolower((string) $user->role) === 'admin'
            && $user->status === 'active'
            && User::where('role', 'admin')
                ->where('status', 'active')
                ->count() <= 1
        ) {
            return back()->withErrors([
                'user' => 'The last active administrator cannot be deleted.',
            ]);
        }

        if ($user->student()->exists()) {
            return back()->withErrors([
                'user' => 'This account has a linked student profile. Remove or reassign that profile before deleting it.',
            ]);
        }

        $references = DB::select(
            'SELECT TABLE_NAME, COLUMN_NAME
             FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
             WHERE REFERENCED_TABLE_SCHEMA = DATABASE()
               AND REFERENCED_TABLE_NAME = ?
               AND REFERENCED_COLUMN_NAME = ?',
            ['users', 'user_id']
        );

        foreach ($references as $reference) {
            if ($reference->TABLE_NAME === 'users') {
                continue;
            }

            $hasReference = DB::table($reference->TABLE_NAME)
                ->where($reference->COLUMN_NAME, $user->user_id)
                ->exists();

            if ($hasReference) {
                return back()->withErrors([
                    'user' => 'This account is referenced by existing records in the '
                        . $reference->TABLE_NAME
                        . ' table. Keep the account to preserve those records.',
                ]);
            }
        }

        if ($user->avatar && $user->avatar !== 'default-avatar.png') {
            Storage::disk('public')->delete($user->avatar);
        }

        $user->delete();

        return redirect()
            ->route('users.index')
            ->with('success', 'User account deleted successfully.');
    }
}
