<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class VisitorLogController extends Controller
{
    private const STATUS_INSIDE = 'Inside';
    private const STATUS_CHECKED_OUT = 'Checked out';

    private const PURPOSES = [
        'reading',
        'studying',
        'research',
        'borrow_return',
        'meeting',
        'other',
    ];

    /**
     * Display all visitor logs.
     * Admin, librarian, and assistant only.
     */
    public function index(Request $request): View
    {
        $this->authorizeLibraryStaff();

        $query = Visitor::query()->with('recorder');

        $this->applyFilters($query, $request);

        $visitorLogs = $query
            ->orderByDesc('visitor_id')
            ->paginate(30)
            ->withQueryString();

        $totalRecords = Visitor::count();

        $studentCount = Visitor::where('visitor_type', 'student')->count();
        $guestCount = Visitor::where('visitor_type', 'guest')->count();
        $teacherCount = Visitor::where('visitor_type', 'teacher')->count();

        $insideCount = $this->activeVisitorsQuery()->count();

        return view('visitor-logs.index', compact(
            'visitorLogs',
            'totalRecords',
            'studentCount',
            'guestCount',
            'teacherCount',
            'insideCount'
        ));
    }

    /**
     * Show check-in form and currently active visitors.
     */
    public function create(): View
    {
        $this->authorizeLibraryStaff();

        $activeVisitors = $this->activeVisitorsQuery()
            ->orderByDesc('visitor_id')
            ->get();

        return view('visitor-logs.check-in', compact('activeVisitors'));
    }

    /**
     * Process barcode or manual check-in submissions.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $this->authorizeLibraryStaff();

        $barcode = trim((string) (
            $request->input('barcode')
            ?: $request->input('student_barcode')
            ?: ''
        ));

        if ($barcode !== '') {
            return $this->processBarcodeScan($request, $barcode);
        }

        $visitorType = strtolower(
            (string) $request->input('visitor_type', 'student')
        );

        if ($visitorType === 'guest') {
            return $this->storeGuest($request, 'guest');
        }

        if ($visitorType === 'teacher') {
            return $this->storeGuest($request, 'teacher');
        }

        if ($visitorType === 'student') {
            return $this->storeStudent($request);
        }

        return back()
            ->withInput()
            ->withErrors([
                'visitor_type' => 'Please select a valid visitor type.',
            ]);
    }

    /**
     * Scan a student's barcode.
     *
     * If the student is already inside, scanning again checks them out.
     * Otherwise, return student details so the UI can select a purpose.
     */
    private function processBarcodeScan(
        Request $request,
        string $code
    ): JsonResponse {
        $student = Student::query()
            ->where('barcode', $code)
            ->orWhere('student_id', $code)
            ->orWhere('tc_number', $code)
            ->first();

        if (!$student) {
            return response()->json([
                'success' => false,
                'message' => 'No student was found for this barcode or ID.',
            ], 404);
        }

        $user = User::query()
            ->where('user_id', $student->user_id)
            ->first();

        if (!$user || strtolower((string) $user->status) !== 'active') {
            return response()->json([
                'success' => false,
                'message' => 'This student account is not active.',
            ], 422);
        }

        $identifiers = array_values(array_unique(array_filter([
            (string) $student->student_id,
            (string) $student->tc_number,
        ])));

        $activeVisit = $this->activeVisitorsQuery()
            ->where('visitor_type', 'student')
            ->whereIn('student_tc', $identifiers)
            ->orderByDesc('visitor_id')
            ->first();

        if ($activeVisit) {
            $activeVisit->time_out = now();
            $activeVisit->status = self::STATUS_CHECKED_OUT;
            $activeVisit->save();

            return response()->json([
                'success' => true,
                'action' => 'checkout',
                'message' => $activeVisit->full_name
                    . ' checked out successfully.',
                'visitor' => [
                    'id' => $activeVisit->visitor_id,
                    'name' => $activeVisit->full_name,
                    'visitor_type' => $activeVisit->visitor_type,
                    'time_in' => $activeVisit->time_in?->format('h:i A'),
                    'time_out' => $activeVisit->time_out?->format('h:i A'),
                    'status' => $activeVisit->status,
                ],
            ]);
        }

        if (!$request->filled('purpose')) {
            return response()->json([
                'success' => true,
                'action' => 'select_purpose',
                'message' => 'Student found. Select a purpose to complete check-in.',
                'student' => [
                    'student_id' => $student->student_id,
                    'tc_number' => $student->tc_number,
                    'name' => trim(
                        ($user->first_name ?? '') . ' ' .
                        ($user->middle_name ?? '') . ' ' .
                        ($user->last_name ?? '')
                    ),
                    'first_name' => $user->first_name ?? '',
                    'middle_name' => $user->middle_name ?? '',
                    'last_name' => $user->last_name ?? '',
                ],
            ]);
        }

        $validated = $request->validate([
            'purpose' => [
                'required',
                'in:' . implode(',', self::PURPOSES),
            ],
            'other_purpose' => [
                'nullable',
                'required_if:purpose,other',
                'string',
                'max:255',
            ],
            'place_visited' => ['nullable', 'string', 'max:255'],
        ]);

        $visitor = Visitor::create([
            'visitor_type' => 'student',
            'student_tc' => $student->student_id ?: $student->tc_number,
            'guest_number' => null,
            'full_name' => trim(
                ($user->first_name ?? '') . ' ' .
                ($user->middle_name ?? '') . ' ' .
                ($user->last_name ?? '')
            ),
            'purpose' => $validated['purpose'],
            'other_purpose' => $validated['other_purpose'] ?? null,
            'place_visited' => $validated['place_visited'] ?? null,
            'year_level' => $student->year_level ?? null,
            'date_visited' => now()->toDateString(),
            'time_in' => now(),
            'time_out' => null,
            'status' => self::STATUS_INSIDE,
            'recorded_by' => Auth::id(),
            'created_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'action' => 'checkin',
            'message' => $visitor->full_name . ' checked in successfully.',
            'visitor' => [
                'id' => $visitor->visitor_id,
                'name' => $visitor->full_name,
                'visitor_type' => $visitor->visitor_type,
                'time_in' => $visitor->time_in?->format('h:i A'),
                'status' => $visitor->status,
            ],
        ]);
    }

    /**
     * Manually check in a student using their ID or barcode.
     */
    private function storeStudent(
        Request $request
    ): JsonResponse|RedirectResponse {
        $validated = $request->validate([
            'student_tc' => ['required', 'string', 'max:100'],
            'purpose' => [
                'required',
                'in:' . implode(',', self::PURPOSES),
            ],
            'other_purpose' => [
                'nullable',
                'required_if:purpose,other',
                'string',
                'max:255',
            ],
            'place_visited' => ['nullable', 'string', 'max:255'],
        ]);

        $identifier = trim($validated['student_tc']);

        $student = Student::query()
            ->where('student_id', $identifier)
            ->orWhere('tc_number', $identifier)
            ->orWhere('barcode', $identifier)
            ->first();

        if (!$student) {
            return back()
                ->withInput()
                ->withErrors([
                    'student_tc' => 'Student ID or barcode was not found.',
                ]);
        }

        $user = User::query()
            ->where('user_id', $student->user_id)
            ->first();

        if (!$user || strtolower((string) $user->status) !== 'active') {
            return back()
                ->withInput()
                ->withErrors([
                    'student_tc' => 'The student account is missing or inactive.',
                ]);
        }

        $identifiers = array_values(array_unique(array_filter([
            (string) $student->student_id,
            (string) $student->tc_number,
        ])));

        $alreadyInside = $this->activeVisitorsQuery()
            ->where('visitor_type', 'student')
            ->whereIn('student_tc', $identifiers)
            ->exists();

        if ($alreadyInside) {
            return back()
                ->withInput()
                ->withErrors([
                    'student_tc' => 'This student is already checked in.',
                ]);
        }

        $visitor = Visitor::create([
            'visitor_type' => 'student',
            'student_tc' => $student->student_id ?: $student->tc_number,
            'guest_number' => null,
            'full_name' => trim(
                ($user->first_name ?? '') . ' ' .
                ($user->middle_name ?? '') . ' ' .
                ($user->last_name ?? '')
            ),
            'purpose' => $validated['purpose'],
            'other_purpose' => $validated['other_purpose'] ?? null,
            'place_visited' => $validated['place_visited'] ?? null,
            'year_level' => $student->year_level ?? null,
            'date_visited' => now()->toDateString(),
            'time_in' => now(),
            'time_out' => null,
            'status' => self::STATUS_INSIDE,
            'recorded_by' => Auth::id(),
            'created_at' => now(),
        ]);

        return redirect()
            ->route('visitor-logs.check-in')
            ->with(
                'success',
                $visitor->full_name . ' checked in successfully.'
            );
    }

    /**
     * Manually check in a teacher or guest.
     */
    private function storeGuest(
        Request $request,
        string $visitorType = 'guest'
    ): JsonResponse|RedirectResponse {
        if (!in_array($visitorType, ['guest', 'teacher'], true)) {
            abort(422, 'Invalid visitor type.');
        }

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'guest_number' => ['nullable', 'string', 'max:100'],
            'purpose' => [
                'required',
                'in:' . implode(',', self::PURPOSES),
            ],
            'other_purpose' => [
                'nullable',
                'required_if:purpose,other',
                'string',
                'max:255',
            ],
            'place_visited' => ['nullable', 'string', 'max:255'],
        ]);

        $fullName = trim(implode(' ', array_filter([
            $validated['first_name'],
            $validated['middle_name'] ?? null,
            $validated['last_name'],
        ])));

        $visitor = Visitor::create([
            'visitor_type' => $visitorType,
            'student_tc' => null,
            'guest_number' => $visitorType === 'guest'
                ? ($validated['guest_number'] ?? null)
                : null,
            'full_name' => $fullName,
            'purpose' => $validated['purpose'],
            'other_purpose' => $validated['other_purpose'] ?? null,
            'place_visited' => $validated['place_visited'] ?? null,
            'year_level' => null,
            'date_visited' => now()->toDateString(),
            'time_in' => now(),
            'time_out' => null,
            'status' => self::STATUS_INSIDE,
            'recorded_by' => Auth::id(),
            'created_at' => now(),
        ]);

        return redirect()
            ->route('visitor-logs.check-in')
            ->with('success', $fullName . ' checked in successfully.');
    }

    /**
     * Manually check out a visitor by visitor record ID.
     */
    public function checkout(
        Request $request
    ): JsonResponse|RedirectResponse {
        $this->authorizeLibraryStaff();

        $validated = $request->validate([
            'visitor_id' => [
                'required',
                'integer',
                'exists:visitors,visitor_id',
            ],
        ]);

        $visitor = $this->activeVisitorsQuery()
            ->where('visitor_id', $validated['visitor_id'])
            ->first();

        if (!$visitor) {
            $message = 'No active check-in was found for this visitor. '
                . 'They may already have checked out.';

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $message,
                ], 404);
            }

            return back()->with('error', $message);
        }

        $visitor->time_out = now();
        $visitor->status = self::STATUS_CHECKED_OUT;
        $visitor->save();

        $message = $visitor->full_name . ' checked out successfully.';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'action' => 'checkout',
                'message' => $message,
                'visitor' => [
                    'id' => $visitor->visitor_id,
                    'name' => $visitor->full_name,
                    'visitor_type' => $visitor->visitor_type,
                    'time_in' => $visitor->time_in?->format('h:i A'),
                    'time_out' => $visitor->time_out?->format('h:i A'),
                    'status' => $visitor->status,
                ],
            ]);
        }

        return redirect()
            ->route('visitor-logs.check-in')
            ->with('success', $message);
    }

    /**
     * Show visitor history.
     *
     * IMPORTANT:
     * history.blade.php expects $visitors, so pass the paginator
     * using that exact variable name.
     */
    public function history(Request $request): View
    {
        $this->authorizeLibraryStaff();

        $query = Visitor::query()->with('recorder');

        $this->applyFilters($query, $request);

        $visitors = $query
            ->orderByDesc('visitor_id')
            ->paginate(30)
            ->withQueryString();

        return view('visitor-logs.history', compact('visitors'));
    }

    /**
     * Display one visitor record.
     */
    public function show(Visitor $visitorLog): View
    {
        $this->authorizeLibraryStaff();

        $visitorLog->load('recorder');

        return view('visitor-logs.show', compact('visitorLog'));
    }

    /**
     * Delete a visitor record.
     */
    public function destroy(Visitor $visitorLog): RedirectResponse
    {
        $this->authorizeLibraryStaff();

        $visitorLog->delete();

        return redirect()
            ->route('visitor-logs.index')
            ->with('success', 'Visitor record deleted successfully.');
    }

    /**
     * Apply search and filters shared by index and history.
     */
    private function applyFilters($query, Request $request): void
    {
        if ($request->filled('search')) {
            $search = trim($request->input('search'));

            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', '%' . $search . '%')
                    ->orWhere('student_tc', 'like', '%' . $search . '%')
                    ->orWhere('guest_number', 'like', '%' . $search . '%');
            });
        }

        if (
            $request->filled('visitor_type') &&
            in_array(
                $request->input('visitor_type'),
                ['student', 'guest', 'teacher'],
                true
            )
        ) {
            $query->where(
                'visitor_type',
                $request->input('visitor_type')
            );
        }

        if ($request->filled('purpose')) {
            $query->where('purpose', $request->input('purpose'));
        }

        if ($request->filled('date')) {
            $query->whereDate('date_visited', $request->input('date'));
        }

        if ($request->filled('status')) {
            $status = strtolower(trim($request->input('status')));

            if (in_array($status, ['inside', 'in', 'checked_in'], true)) {
                $query->whereIn('status', [
                    'Inside',
                    'inside',
                    'In',
                    'in',
                    'Checked In',
                    'checked_in',
                ]);
            } elseif (
                in_array(
                    $status,
                    ['checked out', 'checked_out', 'out', 'completed'],
                    true
                )
            ) {
                $query->whereIn('status', [
                    'Checked out',
                    'checked out',
                    'checked_out',
                    'Out',
                    'out',
                    'Completed',
                    'completed',
                ]);
            } else {
                $query->where('status', $request->input('status'));
            }
        }
    }

    /**
     * Return a query for visitors who are currently inside.
     */
    private function activeVisitorsQuery()
    {
        return Visitor::query()->whereIn('status', [
            self::STATUS_INSIDE,
            'inside',
            'Checked In',
            'checked_in',
            'In',
            'in',
        ]);
    }

    /**
     * Only library staff can manage visitor records.
     */
    private function authorizeLibraryStaff(): void
    {
        $user = Auth::user();

        abort_unless(
            $user && in_array(
                strtolower((string) $user->role),
                ['admin', 'librarian', 'assistant'],
                true
            ),
            403,
            'You are not authorized to manage visitor logs.'
        );
    }
}
