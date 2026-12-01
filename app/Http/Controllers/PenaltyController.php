<?php

namespace App\Http\Controllers;

use App\Models\Penalty;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PenaltyController extends Controller
{
    /**
     * Check whether the current user is a student.
     */
    private function isStudent(): bool
    {
        return Auth::check()
            && strtolower(trim((string) Auth::user()->role)) === 'student';
    }

    /**
     * Check whether the current user is a teacher.
     */
    private function isTeacher(): bool
    {
        return Auth::check()
            && strtolower(trim((string) Auth::user()->role)) === 'teacher';
    }

    /**
     * Check whether the current user is a student or teacher.
     */
    private function isPatron(): bool
    {
        return $this->isStudent() || $this->isTeacher();
    }

    /**
     * Ensure the current account exists and is active.
     */
    private function requireActiveAccount(): void
    {
        $user = Auth::user();

        abort_unless($user, 403, 'Please sign in.');

        abort_unless(
            strtolower(trim((string) $user->status)) === 'active',
            403,
            'Your account is inactive. Please contact the librarian.'
        );
    }

    /**
     * Allow students and teachers to access only their own penalty records.
     * Staff can access all records.
     */
    private function authorizeOwnPenalty(Penalty $penalty): void
    {
        $this->requireActiveAccount();

        $user = Auth::user();
        $role = strtolower(trim((string) $user->role));

        if (in_array($role, ['student', 'teacher'], true)) {
            abort_unless(
                (int) $penalty->user_id === (int) $user->user_id,
                403,
                'You are not authorized to access this penalty record.'
            );

            return;
        }

        abort_unless(
            in_array($role, ['admin', 'librarian', 'assistant'], true),
            403,
            'You are not authorized to access penalty records.'
        );
    }

    /**
     * Only active admin, librarian, and assistant accounts can manage penalties.
     */
    private function requirePenaltyStaff(): void
    {
        $this->requireActiveAccount();

        $role = strtolower(trim((string) Auth::user()->role));

        abort_unless(
            in_array($role, ['admin', 'librarian', 'assistant'], true),
            403,
            'You are not authorized to manage penalties.'
        );
    }

    /**
     * Build a penalty query scoped to the current user's permissions.
     */
    private function scopedPenaltyQuery(): \Illuminate\Database\Eloquent\Builder
    {
        $this->requireActiveAccount();

        $user = Auth::user();
        $role = strtolower(trim((string) $user->role));

        $query = Penalty::query();

        if (in_array($role, ['student', 'teacher'], true)) {
            $query->where('user_id', $user->user_id);
        } elseif (!in_array($role, ['admin', 'librarian', 'assistant'], true)) {
            abort(403, 'You are not authorized to view penalties.');
        }

        return $query;
    }

    /**
     * Apply the optional filters shared by the penalty listing pages.
     */
    private function applyIndexFilters(
        \Illuminate\Database\Eloquent\Builder $query,
        Request $request
    ): void {
        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));

            $query->where(function ($q) use ($search) {
                $q->where('reason', 'like', "%{$search}%")
                    ->orWhere('penalty_id', 'like', "%{$search}%")
                    ->orWhere('transaction_id', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery
                            ->where('student_id', 'like', "%{$search}%")
                            ->orWhere('employee_number', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%");
                    });
            });
        }

        // Support either filter name used by existing Blade forms.
        $type = $request->input(
            'penalty_type',
            $request->input('type')
        );

        if (
            $type !== null
            && $type !== ''
            && in_array($type, ['fine', 'community_service'], true)
        ) {
            $query->where('penalty_type', $type);
        }

        if ($request->filled('payment_status')) {
            $query->where(
                'payment_status',
                $request->input('payment_status')
            );
        }

        if ($request->filled('status')) {
            $query->where('cs_status', $request->input('status'));
        }
    }

    /**
     * Calculate statistics using the same user scope as the listing.
     */
    private function buildStatistics(
        \Illuminate\Database\Eloquent\Builder $query
    ): array {
        return [
            'total' => (clone $query)->count(),

            'unpaid' => (clone $query)
                ->where('payment_status', 'unpaid')
                ->count(),

            'partially_paid' => (clone $query)
                ->where('payment_status', 'partially_paid')
                ->count(),

            'paid' => (clone $query)
                ->where('payment_status', 'paid')
                ->count(),

            'waived' => (clone $query)
                ->where('payment_status', 'waived')
                ->count(),

            'cancelled' => (clone $query)
                ->where('payment_status', 'cancelled')
                ->count(),

            'fine' => (clone $query)
                ->where('penalty_type', 'fine')
                ->count(),

            'community_service' => (clone $query)
                ->where('penalty_type', 'community_service')
                ->count(),

            'outstanding_amount' => (float) (clone $query)
                ->where('penalty_type', 'fine')
                ->sum('remaining_balance'),

            'remaining_hours' => (float) (clone $query)
                ->where('penalty_type', 'community_service')
                ->sum('remaining_hours'),
        ];
    }

    /**
     * Display penalties.
     *
     * Students and teachers see their own records.
     * Authorized staff see all records.
     *
     * IMPORTANT: Do not redirect teachers to teacher.penalties here.
     * That route also calls this method and would create a redirect loop.
     */
    public function index(Request $request): View
    {
        $query = $this->scopedPenaltyQuery();

        $this->applyIndexFilters($query, $request);

        $statistics = $this->buildStatistics(
            $this->scopedPenaltyQuery()
        );

        $penalties = $query
            ->with([
                'user',
                'borrowing.book',
                'assignedBy',
            ])
            ->latest('assigned_date')
            ->paginate(20)
            ->withQueryString();

        // Teacher-specific route uses the dedicated read-only page.
        if ($this->isTeacher()) {
            return view('teacher.penalties', [
                'teacher' => Auth::user(),
                'penalties' => $penalties,
                'statistics' => $statistics,
            ]);
        }

        return view('penalties.index', compact(
            'penalties',
            'statistics'
        ));
    }

    /**
     * Dedicated teacher penalty page.
     * The teacher can view only their own records.
     */
    public function teacherIndex(Request $request): View
    {
        $this->requireActiveAccount();

        abort_unless(
            $this->isTeacher(),
            403,
            'This page is only available to teacher/faculty accounts.'
        );

        $teacher = Auth::user();

        $query = Penalty::query()
            ->where('user_id', $teacher->user_id);

        $this->applyIndexFilters($query, $request);

        $statisticsQuery = Penalty::query()
            ->where('user_id', $teacher->user_id);

        $statistics = $this->buildStatistics($statisticsQuery);

        $penalties = $query
            ->with([
                'user',
                'borrowing.book',
                'assignedBy',
            ])
            ->latest('assigned_date')
            ->paginate(10)
            ->withQueryString();

        return view('teacher.penalties', compact(
            'teacher',
            'penalties',
            'statistics'
        ));
    }

    /**
     * Display the staff penalty creation form.
     */
    public function create(Request $request): View
    {
        $this->requirePenaltyStaff();

        $students = User::query()
            ->whereIn('role', ['student', 'teacher'])
            ->where('status', 'active')
            ->orderBy('first_name')
            ->get();

        $selectedStudent = null;

        if ($request->filled('student_id')) {
            $selectedStudent = $students->firstWhere(
                'user_id',
                $request->input('student_id')
            );
        }

        return view('penalties.create', compact(
            'students',
            'selectedStudent'
        ));
    }

    /**
     * Create a penalty. Staff only.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->requirePenaltyStaff();

        $validated = $request->validate([
            'user_id' => [
                'required',
                'integer',
                Rule::exists('users', 'user_id')->where(
                    fn ($query) => $query
                        ->whereIn('role', ['student', 'teacher'])
                        ->where('status', 'active')
                ),
            ],

            'transaction_id' => [
                'nullable',
                'integer',
                'exists:borrowings,transaction_id',
            ],

            'penalty_type' => [
                'required',
                Rule::in(['fine', 'community_service']),
            ],

            'reason' => ['required', 'string', 'max:255'],
            'overdue_days' => ['nullable', 'integer', 'min:0'],
            'fine_amount' => ['nullable', 'numeric', 'min:0'],
            'assigned_hours' => ['nullable', 'numeric', 'min:0'],
            'completion_deadline' => [
                'nullable',
                'date',
                'after_or_equal:today',
            ],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        // If a borrowing is attached, it must belong to the selected borrower.
        if (!empty($validated['transaction_id'])) {
            $borrowingMatches = DB::table('borrowings')
                ->where('transaction_id', $validated['transaction_id'])
                ->where('user_id', $validated['user_id'])
                ->exists();

            if (!$borrowingMatches) {
                return back()
                    ->withErrors([
                        'transaction_id' =>
                            'The selected borrowing does not belong to this borrower.',
                    ])
                    ->withInput();
            }
        }

        $penalty = DB::transaction(function () use ($validated) {
            $fineAmount = (float) ($validated['fine_amount'] ?? 0);
            $assignedHours = (float) ($validated['assigned_hours'] ?? 0);

            $isFine = $validated['penalty_type'] === 'fine';
            $isCommunityService = !$isFine;

            return Penalty::create([
                'user_id' => $validated['user_id'],
                'transaction_id' => $validated['transaction_id'] ?? null,
                'penalty_type' => $validated['penalty_type'],
                'reason' => $validated['reason'],
                'overdue_days' => $validated['overdue_days'] ?? 0,

                'fine_amount' => $isFine ? $fineAmount : 0,
                'amount_paid' => 0,
                'remaining_balance' => $isFine ? $fineAmount : 0,

                'assigned_hours' => $isCommunityService
                    ? $assignedHours
                    : 0,

                'completed_hours' => 0,

                'remaining_hours' => $isCommunityService
                    ? $assignedHours
                    : 0,

                'completion_deadline' =>
                    $validated['completion_deadline'] ?? null,

                'assigned_date' => today(),
                'assigned_by' => Auth::user()->user_id,

                'payment_status' => $isFine
                    ? ($fineAmount > 0 ? 'unpaid' : 'paid')
                    : 'paid',

                'cs_status' => $isCommunityService
                    ? ($assignedHours > 0 ? 'pending' : 'completed')
                    : 'not_applicable',

                'remarks' => $validated['remarks'] ?? null,
            ]);
        });

        return redirect()
            ->route('penalties.show', $penalty)
            ->with('success', 'Penalty created successfully.');
    }

    /**
     * Display one penalty record.
     */
    public function show(Penalty $penalty): View
    {
        $this->authorizeOwnPenalty($penalty);

        $penalty->load([
            'user',
            'borrowing.book',
            'assignedBy',
        ]);

        if ($this->isTeacher()) {
            return view('teacher.penalty-show', compact('penalty'));
        }

        return view('penalties.show', compact('penalty'));
    }

    /**
     * Staff-only edit form.
     */
    public function edit(Penalty $penalty): View
    {
        $this->requirePenaltyStaff();

        $students = User::query()
            ->whereIn('role', ['student', 'teacher'])
            ->orderBy('first_name')
            ->get();

        return view('penalties.edit', compact(
            'penalty',
            'students'
        ));
    }

    /**
     * Staff-only penalty update.
     */
    public function update(
        Request $request,
        Penalty $penalty
    ): RedirectResponse {
        $this->requirePenaltyStaff();

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],

            'fine_amount' => ['nullable', 'numeric', 'min:0'],

            'assigned_hours' => ['nullable', 'numeric', 'min:0'],

            'completion_deadline' => ['nullable', 'date'],

            'payment_status' => [
                'required',
                Rule::in([
                    'unpaid',
                    'partially_paid',
                    'paid',
                    'waived',
                    'cancelled',
                ]),
            ],

            'status' => [
                'required',
                Rule::in([
                    'pending',
                    'in_progress',
                    'completed',
                    'cancelled',
                ]),
            ],

            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        $isFine = $penalty->isFine();
        $isCommunityService = $penalty->isCommunityService();

        $fineAmount = (float) ($validated['fine_amount'] ?? 0);
        $assignedHours = (float) ($validated['assigned_hours'] ?? 0);

        $amountPaid = (float) $penalty->amount_paid;
        $completedHours = (float) $penalty->completed_hours;

        if ($isFine && $fineAmount < $amountPaid) {
            return back()
                ->withErrors([
                    'fine_amount' =>
                        'The fine cannot be less than the amount already paid.',
                ])
                ->withInput();
        }

        $remainingBalance = $isFine
            ? max(0, $fineAmount - $amountPaid)
            : 0;

        $remainingHours = $isCommunityService
            ? max(0, $assignedHours - $completedHours)
            : 0;

        $paymentStatus = $validated['payment_status'];

        if ($isFine && $paymentStatus === 'unpaid' && $remainingBalance <= 0) {
            $paymentStatus = 'paid';
        }

        if ($isFine && $remainingBalance > 0 && $paymentStatus === 'paid') {
            return back()
                ->withErrors([
                    'payment_status' =>
                        'A fine with an outstanding balance cannot be marked as paid.',
                ])
                ->withInput();
        }

        $penalty->update([
            'reason' => $validated['reason'],

            'fine_amount' => $isFine ? $fineAmount : 0,

            'assigned_hours' => $isCommunityService
                ? $assignedHours
                : 0,

            'remaining_balance' => $remainingBalance,

            'remaining_hours' => $remainingHours,

            'completion_deadline' =>
                $validated['completion_deadline'] ?? null,

            'payment_status' => $isFine
                ? $paymentStatus
                : 'paid',

            'cs_status' => $isCommunityService
                ? $validated['status']
                : 'not_applicable',

            'remarks' => $validated['remarks'] ?? null,
        ]);

        return redirect()
            ->route('penalties.show', $penalty)
            ->with('success', 'Penalty updated successfully.');
    }

    /**
     * Record a fine payment. Staff only.
     */
    public function recordPayment(
        Request $request,
        Penalty $penalty
    ): RedirectResponse {
        $this->requirePenaltyStaff();

        abort_unless(
            $penalty->isFine(),
            422,
            'Payments can only be recorded for fine penalties.'
        );

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
        ]);

        $amount = (float) $validated['amount'];

        DB::transaction(function () use ($penalty, $amount) {
            $lockedPenalty = Penalty::query()
                ->lockForUpdate()
                ->findOrFail($penalty->penalty_id);

            $remaining = max(
                0,
                (float) $lockedPenalty->remaining_balance
            );

            abort_if(
                $remaining <= 0,
                422,
                'This penalty has no outstanding balance.'
            );

            abort_if(
                $amount > $remaining,
                422,
                'The payment exceeds the remaining balance.'
            );

            $newPaid = (float) $lockedPenalty->amount_paid + $amount;

            $newRemaining = max(
                0,
                (float) $lockedPenalty->fine_amount - $newPaid
            );

            $lockedPenalty->update([
                'amount_paid' => $newPaid,
                'remaining_balance' => $newRemaining,
                'payment_status' => $newRemaining <= 0
                    ? 'paid'
                    : 'partially_paid',
            ]);
        });

        return back()->with(
            'success',
            'Payment recorded successfully.'
        );
    }

    /**
     * Record community-service hours. Staff only.
     */
    public function recordService(
        Request $request,
        Penalty $penalty
    ): RedirectResponse {
        $this->requirePenaltyStaff();

        abort_unless(
            $penalty->isCommunityService(),
            422,
            'Service hours can only be recorded for community-service penalties.'
        );

        $validated = $request->validate([
            'hours' => ['required', 'numeric', 'min:0.01'],
        ]);

        $hours = (float) $validated['hours'];

        DB::transaction(function () use ($penalty, $hours) {
            $lockedPenalty = Penalty::query()
                ->lockForUpdate()
                ->findOrFail($penalty->penalty_id);

            $remaining = max(
                0,
                (float) $lockedPenalty->assigned_hours
                    - (float) $lockedPenalty->completed_hours
            );

            abort_if(
                $remaining <= 0,
                422,
                'No community-service hours remain.'
            );

            abort_if(
                $hours > $remaining,
                422,
                'The recorded hours exceed the remaining hours.'
            );

            $completed = (float) $lockedPenalty->completed_hours + $hours;

            $newRemaining = max(
                0,
                (float) $lockedPenalty->assigned_hours - $completed
            );

            $lockedPenalty->update([
                'completed_hours' => $completed,
                'remaining_hours' => $newRemaining,
                'cs_status' => $newRemaining <= 0
                    ? 'completed'
                    : 'in_progress',
            ]);
        });

        return back()->with(
            'success',
            'Community-service hours recorded successfully.'
        );
    }

    /**
     * Backwards-compatible route method.
     */
    public function updateCommunityService(
        Request $request,
        Penalty $penalty
    ): RedirectResponse {
        return $this->recordService($request, $penalty);
    }

    /**
     * Waive a penalty. Staff only.
     */
    public function waive(Penalty $penalty): RedirectResponse
    {
        $this->requirePenaltyStaff();

        if ($penalty->isFine()) {
            $penalty->update([
                'payment_status' => 'waived',
                'remaining_balance' => 0,
            ]);
        } else {
            $penalty->update([
                'cs_status' => 'completed',
                'remaining_hours' => 0,
            ]);
        }

        return back()->with(
            'success',
            'Penalty waived successfully.'
        );
    }

    /**
     * Delete a penalty. Staff only.
     */
    public function destroy(Penalty $penalty): RedirectResponse
    {
        $this->requirePenaltyStaff();

        if (
            in_array(
                $penalty->payment_status,
                ['paid', 'waived'],
                true
            )
            || $penalty->cs_status === 'completed'
        ) {
            return back()->withErrors([
                'penalty' => 'Completed penalties cannot be deleted.',
            ]);
        }

        $penalty->delete();

        return redirect()
            ->route('penalties.index')
            ->with('success', 'Penalty deleted successfully.');
    }
}