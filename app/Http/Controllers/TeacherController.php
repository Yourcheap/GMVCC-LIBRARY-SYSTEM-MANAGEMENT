<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Borrowing;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class TeacherController extends Controller
{
    /**
     * Ensure the signed-in user is an active teacher.
     */
    private function requireTeacher(): User
    {
        $teacher = auth()->user();

        abort_unless(
            $teacher instanceof User &&
            strtolower(trim((string) $teacher->role)) === 'teacher',
            403,
            'This page is only available to teacher/faculty accounts.'
        );

        abort_unless(
            strtolower(trim((string) $teacher->status)) === 'active',
            403,
            'Your account is inactive. Please contact the librarian or administrator.'
        );

        return $teacher;
    }

    /**
     * Display the teacher dashboard.
     */
    public function dashboard()
    {
        $teacher = $this->requireTeacher();

        $teacherBorrowings = Borrowing::where(
            'user_id',
            $teacher->user_id
        );

        $totalBorrowings = (clone $teacherBorrowings)->count();

        $activeBorrowings = (clone $teacherBorrowings)
            ->whereIn('status', ['borrowed', 'overdue'])
            ->count();

        $returnedBorrowings = (clone $teacherBorrowings)
            ->where('status', 'returned')
            ->count();

        $overdueBorrowings = (clone $teacherBorrowings)
            ->where('status', 'overdue')
            ->count();

        $recentBorrowings = Borrowing::with('book')
            ->where('user_id', $teacher->user_id)
            ->orderByDesc('created_at')
            ->take(5)
            ->get();

        return view('teacher.dashboard', compact(
            'teacher',
            'totalBorrowings',
            'activeBorrowings',
            'returnedBorrowings',
            'overdueBorrowings',
            'recentBorrowings'
        ));
    }

    /**
     * Display the book catalog.
     */
    public function books(Request $request)
    {
        $this->requireTeacher();

        $query = Book::query();

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));

            $query->where(function ($builder) use ($search) {
                $builder->where('title', 'like', "%{$search}%")
                    ->orWhere('author', 'like', "%{$search}%")
                    ->orWhere('isbn', 'like', "%{$search}%");
            });
        }

        $books = $query
            ->orderBy('title')
            ->paginate(12)
            ->withQueryString();

        return view('teacher.books', compact('books'));
    }

    /**
     * Display only the signed-in teacher's borrowing records.
     */
    public function borrowings(Request $request)
    {
        $teacher = $this->requireTeacher();

        $query = Borrowing::with('book')
            ->where('user_id', $teacher->user_id);

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));

            $query->where(function ($builder) use ($search) {
                $builder->where(
                    'transaction_id',
                    'like',
                    "%{$search}%"
                )->orWhereHas('book', function ($bookQuery) use ($search) {
                    $bookQuery->where('title', 'like', "%{$search}%")
                        ->orWhere('isbn', 'like', "%{$search}%");
                });
            });
        }

        if ($request->filled('status')) {
            $status = strtolower(
                trim((string) $request->input('status'))
            );

            if (in_array(
                $status,
                ['borrowed', 'overdue', 'returned', 'lost'],
                true
            )) {
                $query->where('status', $status);
            }
        }

        $borrowings = $query
            ->orderByDesc('created_at')
            ->paginate(10)
            ->withQueryString();

        return view('teacher.borrowings', compact('borrowings'));
    }

    /**
     * Display the authenticated teacher's own profile.
     */
    public function profile()
    {
        $teacher = $this->requireTeacher();

        return view('teacher.profile', compact('teacher'));
    }

    /**
     * Update the authenticated teacher's own profile.
     *
     * Teachers cannot modify their role, status, or user ID here.
     */
    public function updateProfile(Request $request)
    {
        $teacher = $this->requireTeacher();

        $validated = $request->validate([
            'first_name' => [
                'required',
                'string',
                'max:100',
            ],

            'last_name' => [
                'required',
                'string',
                'max:100',
            ],

            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')
                    ->ignore($teacher->user_id, 'user_id'),
            ],

            'employee_number' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('users', 'employee_number')
                    ->ignore($teacher->user_id, 'user_id'),
            ],

            'contact_number' => [
                'nullable',
                'string',
                'max:30',
            ],

            'password' => [
                'nullable',
                'string',
                'min:8',
                'confirmed',
            ],
        ], [
            'first_name.required' => 'Please enter your first name.',
            'last_name.required' => 'Please enter your last name.',
            'email.required' => 'Please enter your email address.',
            'email.email' => 'Please enter a valid email address.',
            'email.unique' => 'This email address is already being used.',
            'employee_number.unique' =>
                'This employee number is already assigned to another account.',
            'password.min' =>
                'Your new password must contain at least 8 characters.',
            'password.confirmed' =>
                'The password confirmation does not match.',
        ]);

        /*
         * Update only the fields that this profile form is allowed
         * to change.
         */
        $teacher->first_name = trim($validated['first_name']);
        $teacher->last_name = trim($validated['last_name']);
        $teacher->email = trim($validated['email']);

        $teacher->employee_number =
            isset($validated['employee_number'])
                && trim($validated['employee_number']) !== ''
                    ? trim($validated['employee_number'])
                    : null;

        $teacher->contact_number =
            isset($validated['contact_number'])
                && trim($validated['contact_number']) !== ''
                    ? trim($validated['contact_number'])
                    : null;

        /*
         * Do not change the existing password when the password
         * field is blank.
         *
         * This uses password_hash to match your existing controller.
         * Confirm that your User model and authentication setup use
         * this column for the account password.
         */
        if (!empty($validated['password'])) {
            $teacher->password_hash = Hash::make(
                $validated['password']
            );
        }

        // Role, status, and user_id remain unchanged.
        $teacher->save();

        return redirect()
            ->route('teacher.profile')
            ->with(
                'success',
                'Your profile has been updated successfully.'
            );
    }
}
