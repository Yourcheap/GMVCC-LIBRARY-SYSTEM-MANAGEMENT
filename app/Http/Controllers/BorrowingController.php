<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Borrowing;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BorrowingController extends Controller
{
    /**
     * Display borrowing transactions.
     */
    public function index(Request $request)
    {
        $user = auth()->user();

        $query = Borrowing::with([
            'book',
            'user',
            'processor',
        ])->orderByDesc('borrowed_date');

        if ($user && $user->isStudent()) {
            $query->where('user_id', $user->user_id);
        }

        $this->applySearchAndStatusFilters($query, $request);

        $borrowings = $query->paginate(15)->withQueryString();

        foreach ($borrowings as $borrowing) {
            $this->refreshDisplayedOverdueStatus($borrowing);
        }

        return view('borrowings.index', compact('borrowings'));
    }

    /**
     * Display borrowing history.
     */
    public function history(Request $request)
    {
        $user = auth()->user();

        $query = Borrowing::with([
            'book',
            'user',
            'processor',
        ])->orderByDesc('borrowed_date');

        if ($user && $user->isStudent()) {
            $query->where('user_id', $user->user_id);
        }

        $this->applySearchAndStatusFilters($query, $request);

        if ($request->filled('date_from')) {
            try {
                $query->where(
                    'borrowed_date',
                    '>=',
                    Carbon::parse($request->input('date_from'))->startOfDay()
                );
            } catch (\Throwable $e) {
                // Ignore an invalid date filter.
            }
        }

        if ($request->filled('date_to')) {
            try {
                $query->where(
                    'borrowed_date',
                    '<=',
                    Carbon::parse($request->input('date_to'))->endOfDay()
                );
            } catch (\Throwable $e) {
                // Ignore an invalid date filter.
            }
        }

        $borrowings = $query->paginate(20)->withQueryString();

        foreach ($borrowings as $borrowing) {
            $this->refreshDisplayedOverdueStatus($borrowing);
        }

        return view('borrowings.history', compact('borrowings'));
    }

    /**
     * Print borrowing history.
     */
    public function printHistory(Request $request)
    {
        $user = auth()->user();

        $query = Borrowing::with([
            'book',
            'user',
            'processor',
        ])->orderByDesc('borrowed_date');

        if ($user && $user->isStudent()) {
            $query->where('user_id', $user->user_id);
        }

        $this->applySearchAndStatusFilters($query, $request);

        if ($request->filled('date_from')) {
            try {
                $query->where(
                    'borrowed_date',
                    '>=',
                    Carbon::parse($request->input('date_from'))->startOfDay()
                );
            } catch (\Throwable $e) {
                // Ignore an invalid date filter.
            }
        }

        if ($request->filled('date_to')) {
            try {
                $query->where(
                    'borrowed_date',
                    '<=',
                    Carbon::parse($request->input('date_to'))->endOfDay()
                );
            } catch (\Throwable $e) {
                // Ignore an invalid date filter.
            }
        }

        $borrowings = $query->get();

        foreach ($borrowings as $borrowing) {
            $this->refreshDisplayedOverdueStatus($borrowing);
        }

        return view('borrowings.print-history', compact('borrowings'));
    }

    /**
     * Shared search and status filters.
     */
    private function applySearchAndStatusFilters($query, Request $request): void
    {
        if ($request->filled('search')) {
            $search = trim($request->input('search'));

            $query->where(function ($q) use ($search) {
                $q->where('transaction_id', 'like', "%{$search}%")
                    ->orWhere('guest_name', 'like', "%{$search}%")
                    ->orWhere('guest_contact', 'like', "%{$search}%")
                    ->orWhere('guest_address', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('student_id', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    })
                    ->orWhereHas('book', function ($bookQuery) use ($search) {
                        $bookQuery->where('title', 'like', "%{$search}%")
                            ->orWhere('isbn', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('status')) {
            $status = $request->input('status');

            if (in_array($status, [
                'borrowed',
                'overdue',
                'returned',
                'lost',
            ], true)) {
                $query->where('status', $status);
            }
        }
    }

    /**
     * Update overdue status for display only.
     */
    private function refreshDisplayedOverdueStatus(Borrowing $borrowing): void
    {
        if (
            in_array($borrowing->status, ['borrowed', 'overdue'], true) &&
            $borrowing->due_date &&
            Carbon::parse($borrowing->due_date)->isBefore(now())
        ) {
            $borrowing->status = 'overdue';
        }
    }

    /**
     * Show the new borrowing form.
     */
    public function create()
    {
        $this->ensureCanManageLibrary();

        $books = Book::query()
            ->where('status', 'available')
            ->where('available_copies', '>', 0)
            ->orderBy('title')
            ->get();

        $students = User::query()
            ->where('role', 'student')
            ->where('status', 'active')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        $teachers = User::query()
            ->whereIn('role', ['teacher', 'faculty'])
            ->where('status', 'active')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        return view('borrowings.create', compact(
            'books',
            'students',
            'teachers'
        ));
    }

    /**
     * Save a borrowing transaction using the manual borrower form.
     */
    public function store(Request $request)
    {
        $this->ensureCanManageLibrary();

        $validated = $request->validate([
            'borrower_type' => [
                'required',
                Rule::in(['student', 'teacher', 'guest']),
            ],

            'borrower_first_name' => [
                'required',
                'string',
                'max:100',
            ],

            'borrower_middle_name' => [
                'nullable',
                'string',
                'max:100',
            ],

            'borrower_last_name' => [
                'required',
                'string',
                'max:100',
            ],

            'borrower_contact' => [
                'required',
                'string',
                'max:50',
            ],

            'borrower_email' => [
                'nullable',
                'email',
                'max:150',
            ],

            'borrower_address' => [
                'required',
                'string',
                'max:500',
            ],

            'borrower_organization' => [
                'nullable',
                'string',
                'max:150',
            ],

            'borrower_reference_number' => [
                'nullable',
                'string',
                'max:100',
            ],

            'book_id' => [
                'required',
                'integer',
                'exists:books,book_id',
            ],

            'due_date' => [
                'required',
                'date',
            ],

            'remarks' => [
                'nullable',
                'string',
                'max:2000',
            ],
        ]);

        $firstName = trim($validated['borrower_first_name']);
        $middleName = trim($validated['borrower_middle_name'] ?? '');
        $lastName = trim($validated['borrower_last_name']);

        $fullName = trim(
            $firstName .
            ($middleName !== '' ? ' ' . $middleName : '') .
            ' ' . $lastName
        );

        $contact = trim($validated['borrower_contact']);
        $address = trim($validated['borrower_address']);

        try {
            $dueDate = Carbon::parse($validated['due_date']);
        } catch (\Throwable $e) {
            return back()
                ->withInput()
                ->withErrors([
                    'due_date' => 'Please enter a valid due date.',
                ]);
        }

        if ($dueDate->isBefore(now())) {
            return back()
                ->withInput()
                ->withErrors([
                    'due_date' => 'The due date cannot be in the past.',
                ]);
        }

        $maxActiveBooks = (int) config(
            'library.borrowing.max_active_books',
            config('library.max_active_books', 5)
        );

        $maxActiveBooks = max(1, $maxActiveBooks);

        try {
            DB::transaction(function () use (
                $validated,
                $fullName,
                $contact,
                $address,
                $dueDate,
                $maxActiveBooks
            ) {
                $book = Book::query()
                    ->where('book_id', $validated['book_id'])
                    ->lockForUpdate()
                    ->first();

                if (!$book) {
                    throw new \RuntimeException(
                        'The selected book could not be found.'
                    );
                }

                if (
                    $book->status !== 'available' ||
                    (int) $book->available_copies < 1
                ) {
                    throw new \RuntimeException(
                        'The selected book is no longer available.'
                    );
                }

                /*
                 * Manual entries have no registered user_id.
                 * Match the borrower by name and contact details
                 * when enforcing the active-book limit.
                 */
                $activeCount = Borrowing::query()
                    ->whereIn('status', ['borrowed', 'overdue'])
                    ->whereNull('user_id')
                    ->whereRaw(
                        'LOWER(TRIM(guest_name)) = ?',
                        [mb_strtolower($fullName)]
                    )
                    ->where('guest_contact', $contact)
                    ->count();

                if ($activeCount >= $maxActiveBooks) {
                    throw new \RuntimeException(
                        "This borrower has reached the maximum of {$maxActiveBooks} active borrowed books."
                    );
                }

                /*
                 * IMPORTANT:
                 * The existing guest columns store the full name,
                 * contact number, and address for all manual entries.
                 * Additional form fields require database columns
                 * before they can be permanently stored.
                 */
                Borrowing::create([
                    'borrower_type' => $validated['borrower_type'],
                    'user_id' => null,
                    'guest_name' => $fullName,
                    'guest_contact' => $contact,
                    'guest_address' => $address,
                    'book_id' => $book->book_id,
                    'borrowed_date' => now(),
                    'due_date' => $dueDate,
                    'return_date' => null,
                    'status' => 'borrowed',
                    'processed_by' => auth()->user()->user_id,
                    'remarks' => $validated['remarks'] ?? null,
                ]);

                $book->available_copies =
                    (int) $book->available_copies - 1;

                $book->status = $book->available_copies > 0
                    ? 'available'
                    : 'unavailable';

                $book->save();
            });
        } catch (\RuntimeException $e) {
            return back()
                ->withInput()
                ->withErrors([
                    'book_id' => $e->getMessage(),
                ]);
        } catch (\Throwable $e) {
            report($e);

            return back()
                ->withInput()
                ->withErrors([
                    'book_id' => 'The borrowing could not be saved. Check your database columns and Borrowing model, then try again.',
                ]);
        }

        return redirect()
            ->route('borrowings.index')
            ->with('success', 'Borrowing transaction created successfully.');
    }

    /**
     * Display a borrowing transaction.
     */
    public function show(Borrowing $borrowing)
    {
        $this->authorizeStudentBorrowing($borrowing);

        $borrowing->load([
            'book',
            'user',
            'processor',
            'penalty',
        ]);

        $this->refreshDisplayedOverdueStatus($borrowing);

        return view('borrowings.show', compact('borrowing'));
    }

    /**
     * Show the edit form.
     */
    public function edit(Borrowing $borrowing)
    {
        $this->ensureCanManageLibrary();

        $borrowing->load(['book', 'user', 'processor']);

        $books = Book::query()
            ->orderBy('title')
            ->get();

        $students = User::query()
            ->where('role', 'student')
            ->where('status', 'active')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        $teachers = User::query()
            ->whereIn('role', ['teacher', 'faculty'])
            ->where('status', 'active')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        return view('borrowings.edit', compact(
            'borrowing',
            'books',
            'students',
            'teachers'
        ));
    }

    /**
     * Update a borrowing transaction.
     */
    public function update(Request $request, Borrowing $borrowing)
    {
        $this->ensureCanManageLibrary();

        $validated = $request->validate([
            'due_date' => ['required', 'date'],
            'status' => [
                'required',
                Rule::in(['borrowed', 'overdue', 'returned', 'lost']),
            ],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        if (
            $borrowing->status === 'returned' &&
            $validated['status'] !== 'returned'
        ) {
            return back()->withErrors([
                'status' => 'A returned borrowing cannot be reopened.',
            ]);
        }

        if (
            $borrowing->return_date !== null &&
            $validated['status'] !== 'returned'
        ) {
            return back()->withErrors([
                'status' => 'This transaction already has a return date and must remain returned.',
            ]);
        }

        try {
            $dueDate = Carbon::parse($validated['due_date']);
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors([
                'due_date' => 'The due date is invalid.',
            ]);
        }

        if (
            in_array($validated['status'], ['borrowed', 'overdue'], true) &&
            $borrowing->borrowed_date &&
            $dueDate->isBefore(Carbon::parse($borrowing->borrowed_date))
        ) {
            return back()->withInput()->withErrors([
                'due_date' => 'The due date cannot be before the borrowed date.',
            ]);
        }

        $status = $validated['status'];

        if (
            in_array($status, ['borrowed', 'overdue'], true) &&
            $dueDate->isBefore(now())
        ) {
            $status = 'overdue';
        } elseif (
            $status === 'overdue' &&
            !$dueDate->isBefore(now())
        ) {
            $status = 'borrowed';
        }

        $borrowing->due_date = $dueDate;
        $borrowing->status = $status;
        $borrowing->remarks = $validated['remarks'] ?? null;
        $borrowing->save();

        return redirect()
            ->route('borrowings.show', $borrowing)
            ->with('success', 'Borrowing transaction updated successfully.');
    }

    /**
     * Renew a borrowing transaction.
     */
    public function renew(Borrowing $borrowing)
    {
        $this->ensureCanManageLibrary();

        if ($borrowing->status === 'returned' || $borrowing->return_date) {
            return back()->withErrors([
                'renewal' => 'A returned borrowing cannot be renewed.',
            ]);
        }

        if ($borrowing->status === 'lost') {
            return back()->withErrors([
                'renewal' => 'A lost book cannot be renewed.',
            ]);
        }

        $maxRenewals = max(1, (int) config(
            'library.max_renewals',
            env('LIBRARY_MAX_RENEWALS', 2)
        ));

        $renewalDays = max(1, (int) config(
            'library.renewal_days',
            env('LIBRARY_RENEWAL_DAYS', 7)
        ));

        $remarks = trim((string) ($borrowing->remarks ?? ''));

        $renewalCount = preg_match_all('/\[RENEWAL\]/i', $remarks);
        $renewalCount = $renewalCount === false ? 0 : $renewalCount;

        if ($renewalCount >= $maxRenewals) {
            return back()->withErrors([
                'renewal' => "The maximum of {$maxRenewals} renewals has been reached.",
            ]);
        }

        $currentDueDate = $borrowing->due_date
            ? Carbon::parse($borrowing->due_date)
            : now();

        $newDueDate = $currentDueDate->isBefore(now())
            ? now()->copy()->addDays($renewalDays)
            : $currentDueDate->copy()->addDays($renewalDays);

        $renewalNumber = $renewalCount + 1;

        $renewalNote = sprintf(
            '[RENEWAL] Renewal #%d on %s — new due date: %s',
            $renewalNumber,
            now()->format('Y-m-d H:i'),
            $newDueDate->format('Y-m-d H:i')
        );

        $borrowing->remarks = $remarks !== ''
            ? $remarks . PHP_EOL . $renewalNote
            : $renewalNote;

        $borrowing->due_date = $newDueDate;
        $borrowing->status = 'borrowed';
        $borrowing->save();

        return redirect()
            ->route('borrowings.show', $borrowing)
            ->with(
                'success',
                "Book renewed successfully. New due date: " .
                $newDueDate->format('F j, Y g:i A') . '.'
            );
    }

    /**
     * Return a borrowed book.
     */
    public function returnBook(Borrowing $borrowing)
    {
        $this->ensureCanManageLibrary();

        if ($borrowing->status === 'returned') {
            return back()->withErrors([
                'return' => 'This book has already been returned.',
            ]);
        }

        if ($borrowing->status === 'lost') {
            return back()->withErrors([
                'return' => 'A lost book cannot be returned through the normal return process.',
            ]);
        }

        try {
            DB::transaction(function () use ($borrowing) {
                $book = Book::query()
                    ->where('book_id', $borrowing->book_id)
                    ->lockForUpdate()
                    ->first();

                if (!$book) {
                    throw new \RuntimeException(
                        'The associated book could not be found.'
                    );
                }

                $borrowing->return_date = now();
                $borrowing->status = 'returned';
                $borrowing->processed_by = auth()->user()->user_id;
                $borrowing->save();

                $book->available_copies = min(
                    (int) $book->total_copies,
                    (int) $book->available_copies + 1
                );

                $book->status = $book->available_copies > 0
                    ? 'available'
                    : 'unavailable';

                $book->save();
            });
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors([
                'return' => 'The book could not be returned. Please try again.',
            ]);
        }

        return back()->with('success', 'Book returned successfully.');
    }

    /**
     * Delete a borrowing transaction.
     */
    public function destroy(Borrowing $borrowing)
    {
        $this->ensureCanManageLibrary();

        if ($borrowing->status === 'returned') {
            return back()->withErrors([
                'delete' => 'Returned borrowing records cannot be deleted.',
            ]);
        }

        try {
            DB::transaction(function () use ($borrowing) {
                if (
                    in_array(
                        $borrowing->status,
                        ['borrowed', 'overdue'],
                        true
                    )
                ) {
                    $book = Book::query()
                        ->where('book_id', $borrowing->book_id)
                        ->lockForUpdate()
                        ->first();

                    if ($book) {
                        $book->available_copies = min(
                            (int) $book->total_copies,
                            (int) $book->available_copies + 1
                        );

                        $book->status = $book->available_copies > 0
                            ? 'available'
                            : 'unavailable';

                        $book->save();
                    }
                }

                $borrowing->delete();
            });
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors([
                'delete' => 'The borrowing record could not be deleted.',
            ]);
        }

        return redirect()
            ->route('borrowings.index')
            ->with('success', 'Borrowing transaction deleted successfully.');
    }

    /**
     * Check whether the current user can manage library transactions.
     */
    protected function ensureCanManageLibrary(): void
    {
        $user = auth()->user();

        if (!$user) {
            abort(403, 'You must be logged in to manage borrowings.');
        }

        if (!$user->canManageLibrary()) {
            abort(
                403,
                'Only authorized library staff can manage borrowing transactions.'
            );
        }
    }

    /**
     * Students can only view their own borrowing records.
     */
    protected function authorizeStudentBorrowing(
        Borrowing $borrowing
    ): void {
        $user = auth()->user();

        if (!$user) {
            abort(403, 'You must be logged in.');
        }

        if ($user->canManageLibrary()) {
            return;
        }

        if (
            $user->isStudent() &&
            (int) $borrowing->user_id === (int) $user->user_id
        ) {
            return;
        }

        abort(403, 'You are not authorized to view this borrowing record.');
    }
}
