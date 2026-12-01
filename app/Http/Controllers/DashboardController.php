<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\Book;
use App\Models\Borrowing;
use App\Models\Penalty;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Redirect each authenticated user to the correct portal.
     */
    public function index(): View|RedirectResponse
    {
        $user = Auth::user();

        if (!$user) {
            return redirect()->route('login');
        }

        abort_unless(
            strtolower(trim((string) $user->status)) === 'active',
            403,
            'Your account is inactive. Please contact the librarian.'
        );

        $role = strtolower(trim((string) $user->role));

        switch ($role) {
            case 'admin':
                return $this->administratorDashboard();

            case 'librarian':
                return $this->librarianDashboard();

            case 'assistant':
                return redirect()->route('assistant.dashboard');

            case 'student':
                return redirect()->route('student.dashboard');

            case 'teacher':
                return redirect()->route('teacher.dashboard');

            default:
                abort(403, 'Your account role is not authorized to access a dashboard.');
        }
    }

    /**
     * Verify the current role before opening the Admin dashboard.
     */
    public function adminPortal(): View
    {
        $this->authorizeRole('admin');

        return $this->administratorDashboard();
    }

    /**
     * Verify the current role before opening the Librarian dashboard.
     */
    public function librarianPortal(): View
    {
        $this->authorizeRole('librarian');

        return $this->librarianDashboard();
    }

    /**
     * Assistant dashboard route handler.
     */
    public function assistantPortal(): View
    {
        $this->authorizeRole('assistant');

        return $this->assistantDashboard();
    }

    /**
     * Student dashboard route handler.
     */
    public function studentPortal(): View
    {
        $this->authorizeRole('student');

        return $this->studentDashboard();
    }

    /**
     * Teacher dashboard route handler.
     *
     * Teacher dashboard remains in TeacherController.
     */
    private function authorizeRole(string $role): void
    {
        $user = Auth::user();

        abort_unless($user, 401, 'Please log in.');

        abort_unless(
            strtolower(trim((string) $user->role)) === $role,
            403,
            'You are not authorized to access this portal.'
        );

        abort_unless(
            strtolower(trim((string) $user->status)) === 'active',
            403,
            'Your account is inactive. Please contact the librarian.'
        );
    }

    /**
     * Administrator dashboard.
     */
    protected function administratorDashboard(): View
    {
        $totalBooks = (int) Book::sum('total_copies');

        $availableBooks = (int) Book::sum('available_copies');

        $borrowedBooks = (int) Borrowing::query()
            ->whereIn('status', ['borrowed', 'overdue'])
            ->count();

        $overdueBooks = (int) Borrowing::query()
            ->whereIn('status', ['borrowed', 'overdue'])
            ->whereDate('due_date', '<', today())
            ->count();

        $totalStudents = (int) User::query()
            ->where('role', 'student')
            ->count();

        $currentVisitors = (int) DB::table('visitors')
            ->whereIn(
                DB::raw('LOWER(status)'),
                ['inside', 'checked_in', 'in']
            )
            ->count();

        $pendingPenalties = (int) Penalty::query()
            ->whereIn('cs_status', ['pending', 'in_progress'])
            ->count();

        $recentBorrowings = Borrowing::query()
            ->with(['book', 'user'])
            ->latest('borrowed_date')
            ->limit(8)
            ->get();

        $recentReturns = Borrowing::query()
            ->with(['book', 'user'])
            ->whereNotNull('return_date')
            ->latest('return_date')
            ->limit(8)
            ->get();

        return view('dashboards.admin', compact(
            'totalBooks',
            'availableBooks',
            'borrowedBooks',
            'overdueBooks',
            'totalStudents',
            'currentVisitors',
            'pendingPenalties',
            'recentBorrowings',
            'recentReturns'
        ));
    }

    /**
     * Librarian dashboard.
     * Keeps the existing librarian dashboard view and statistics.
     */
    protected function librarianDashboard(): View
    {
        $totalBooks = (int) Book::sum('total_copies');

        $availableBooks = (int) Book::sum('available_copies');

        $borrowedBooks = (int) Borrowing::query()
            ->whereIn('status', ['borrowed', 'overdue'])
            ->count();

        $overdueBooks = (int) Borrowing::query()
            ->whereIn('status', ['borrowed', 'overdue'])
            ->whereDate('due_date', '<', today())
            ->count();

        return view('dashboards.librarian', compact(
            'totalBooks',
            'availableBooks',
            'borrowedBooks',
            'overdueBooks'
        ));
    }

    /**
     * Assistant dashboard.
     */
    protected function assistantDashboard(): View
    {
        $today = today();

        // Main statistics
        $totalBooks = (int) Book::sum('total_copies');

        $availableBooks = (int) Book::sum('available_copies');

        $totalStudents = (int) User::query()
            ->where('role', 'student')
            ->count();

        $activeBorrowings = (int) Borrowing::query()
            ->whereIn('status', ['borrowed', 'overdue'])
            ->count();

        $returnedBooks = (int) Borrowing::query()
            ->where('status', 'returned')
            ->count();

        $overdueBooks = (int) Borrowing::query()
            ->whereIn('status', ['borrowed', 'overdue'])
            ->whereDate('due_date', '<', $today)
            ->count();

        $todayVisitors = (int) DB::table('visitors')
            ->whereDate('date_visited', $today)
            ->count();

        $currentVisitors = (int) DB::table('visitors')
            ->whereIn(
                DB::raw('LOWER(status)'),
                ['inside', 'checked_in', 'in']
            )
            ->count();

        // Recent borrowing activity
        $recentBorrowings = Borrowing::query()
            ->with(['book', 'user'])
            ->latest('borrowed_date')
            ->limit(6)
            ->get();

        $recentReturns = Borrowing::query()
            ->with(['book', 'user'])
            ->whereNotNull('return_date')
            ->latest('return_date')
            ->limit(6)
            ->get();

        // Most borrowed books
        $mostBorrowedRows = Borrowing::query()
            ->select(
                'book_id',
                DB::raw('COUNT(*) as borrow_count')
            )
            ->groupBy('book_id')
            ->orderByDesc('borrow_count')
            ->limit(6)
            ->get();

        $mostBorrowed = $mostBorrowedRows
            ->map(function ($row) {
                $book = Book::find($row->book_id);

                return [
                    'title' => $book?->title ?? 'Unknown book',
                    'count' => (int) $row->borrow_count,
                ];
            })
            ->values();

        // MOST ACTIVE BORROWERS
        $topBorrowers = \Illuminate\Support\Facades\DB::table('borrowings')
        ->join('users', 'borrowings.user_id', '=', 'users.user_id')
        ->select(
            'users.user_id',
            'users.first_name',
            'users.last_name',
            \Illuminate\Support\Facades\DB::raw('COUNT(*) as borrow_count')
        )
        ->groupBy(
            'users.user_id',
            'users.first_name',
            'users.last_name'
        )
        ->orderByDesc('borrow_count')
        ->limit(5)
        ->get()
        ->map(function ($borrower) {
            $firstName = trim($borrower->first_name ?? '');
            $lastName = trim($borrower->last_name ?? '');

            $borrower->name = trim($firstName . ' ' . $lastName);

            if ($borrower->name === '') {
                $borrower->name = 'Unnamed Borrower';
            }

            return $borrower;
    });
       // Visitor trend: last seven days
        $visitorTrend = collect(range(6, 0))
            ->map(function ($daysAgo) use ($today) {
                $date = $today->copy()->subDays($daysAgo);

                return [
                    'date' => $date->format('Y-m-d'),
                    'label' => $date->format('M d'),
                    'count' => (int) DB::table('visitors')
                        ->whereDate('date_visited', $date)
                        ->count(),
                ];
            })
            ->values();

        // Visitor hours: today
        $visitorHours = collect(range(0, 23))
            ->map(function ($hour) use ($today) {
                return [
                    'hour' => $hour,
                    'label' => sprintf('%02d:00', $hour),
                    'count' => (int) DB::table('visitors')
                        ->whereDate('date_visited', $today)
                        ->whereRaw('HOUR(time_in) = ?', [$hour])
                        ->count(),
                ];
            })
            ->values();

        // Borrowing trend: last seven days
        $borrowingTrend = collect(range(6, 0))
            ->map(function ($daysAgo) use ($today) {
                $date = $today->copy()->subDays($daysAgo);

                return [
                    'date' => $date->format('Y-m-d'),
                    'label' => $date->format('M d'),
                    'count' => (int) Borrowing::query()
                        ->whereDate('borrowed_date', $date)
                        ->count(),
                ];
            })
            ->values();

        // Published announcements
        $announcements = Announcement::query()
            ->where('status', 'published')
            ->where(function ($query) {
                $query->whereNull('published_at')
                    ->orWhere('published_at', '<=', now());
            })
            ->where(function ($query) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>=', now());
            })
            ->latest('published_at')
            ->limit(5)
            ->get();

        return view('dashboards.assistant', compact(
            'totalBooks',
            'availableBooks',
            'totalStudents',
            'activeBorrowings',
            'returnedBooks',
            'overdueBooks',
            'todayVisitors',
            'currentVisitors',
            'recentBorrowings',
            'recentReturns',
            'mostBorrowed',
            'topBorrowers',
            'visitorTrend',
            'visitorHours',
            'borrowingTrend',
            'announcements'
        ));
    }

    /**
     * Student dashboard.
     * Student records are scoped to the currently authenticated student.
     */
    protected function studentDashboard(): View
    {
        $user = Auth::user();

        abort_unless(
            $user && strtolower(trim((string) $user->role)) === 'student',
            403,
            'This dashboard is only available to student accounts.'
        );

        abort_unless(
            strtolower(trim((string) $user->status)) === 'active',
            403,
            'Your account is inactive. Please contact the librarian.'
        );

        $borrowingsQuery = Borrowing::query()
            ->where('user_id', $user->user_id);

        $myBorrowings = (clone $borrowingsQuery)
            ->whereIn('status', ['borrowed', 'overdue'])
            ->count();

        $returnedBooks = (clone $borrowingsQuery)
            ->where('status', 'returned')
            ->count();

        $currentBorrowings = (clone $borrowingsQuery)
            ->with('book')
            ->whereIn('status', ['borrowed', 'overdue'])
            ->orderBy('due_date')
            ->get();

        $overdueBorrowings = (clone $borrowingsQuery)
            ->with('book')
            ->whereIn('status', ['borrowed', 'overdue'])
            ->whereDate('due_date', '<', today())
            ->orderBy('due_date')
            ->get();

        $overdueBooks = $overdueBorrowings->count();

        $totalPenalty = (float) Penalty::query()
            ->where('user_id', $user->user_id)
            ->sum('remaining_balance');

        return view('dashboards.student', compact(
            'myBorrowings',
            'returnedBooks',
            'overdueBooks',
            'totalPenalty',
            'currentBorrowings',
            'overdueBorrowings'
        ));
    }
}
