<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Illuminate\Support\Str;

class StudentController extends Controller
{
    /**
     * Display all students.
     */
    public function index(Request $request): View
    {
        $query = Student::with('user');

        if ($request->filled('search')) {
            $search = trim($request->input('search'));

            $query->where(function ($q) use ($search) {
                $q->where('student_id', 'like', "%{$search}%")
                    ->orWhere('tc_number', 'like', "%{$search}%")
                    ->orWhere('barcode', 'like', "%{$search}%")
                    ->orWhere('course', 'like', "%{$search}%")
                    ->orWhere('section', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery
                            ->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('course')) {
            $query->where('course', $request->input('course'));
        }

        if ($request->filled('year_level')) {
            $query->where('year_level', $request->input('year_level'));
        }

        $students = $query
            ->latest('created_at')
            ->paginate(15)
            ->withQueryString();

        $courses = Student::query()
            ->whereNotNull('course')
            ->where('course', '!=', '')
            ->distinct()
            ->orderBy('course')
            ->pluck('course');

        $yearLevels = Student::query()
            ->whereNotNull('year_level')
            ->where('year_level', '!=', '')
            ->distinct()
            ->orderBy('year_level')
            ->pluck('year_level');

        return view('students.index', compact(
            'students',
            'courses',
            'yearLevels'
        ));
    }

    /**
     * Show the create student form.
     */
    public function create(): View
    {
        return view('students.create');
    }

    /**
     * Store a new student and corresponding user account.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'student_id' => [
                'required',
                'string',
                'max:50',
                'unique:students,student_id',
                'unique:users,student_id',
            ],

            'tc_number' => [
                'nullable',
                'string',
                'max:50',
            ],

            'contact_number' => [
                'nullable',
                'string',
                'max:50',
            ],

            'email' => [
                'required',
                'email',
                'max:150',
                'unique:users,email',
            ],

            'course' => [
                'nullable',
                'string',
                'max:100',
            ],

            'year_level' => [
                'nullable',
                'string',
                'max:50',
            ],

            'section' => [
                'nullable',
                'string',
                'max:100',
            ],

            'community_service_hours_required' => [
                'nullable',
                'integer',
                'min:0',
                'max:10000',
            ],

            'photo' => [
                'nullable',
                'image',
                'mimes:jpeg,png,jpg,webp',
                'max:2048',
            ],

            'password' => [
                'required',
                'string',
                'min:8',
                'confirmed',
            ],
        ]);

        [$firstName, $lastName] = $this->splitName($validated['name']);

        $photoPath = null;

        DB::beginTransaction();

        try {
            /*
             * Create the student's login account first.
             */
            $user = User::create([
                'student_id' => $validated['student_id'],
                'employee_number' => null,
                'contact_number' => $validated['contact_number'] ?? null,
                'email' => $validated['email'],
                'password_hash' => Hash::make($validated['password']),
                'first_name' => $firstName,
                'last_name' => $lastName,
                'role' => 'student',
                'year_level' => $validated['year_level'] ?? null,
                'course' => $validated['course'] ?? null,
                'avatar' => null,
                'status' => 'active',
            ]);

            /*
             * Upload student photo if provided.
             */
            if ($request->hasFile('photo')) {
                $photoPath = $request->file('photo')->store(
                    'students/photos',
                    'public'
                );
            }

            /*
             * Generate a barcode only when one does not already exist.
             */
            $barcode = $this->generateUniqueBarcode(
                $validated['student_id']
            );

            /*
             * Create the student profile.
             */
            Student::create([
                'user_id' => $user->user_id,
                'student_id' => $validated['student_id'],
                'barcode' => $barcode,
                'tc_number' => $validated['tc_number'] ?? null,
                'course' => $validated['course'] ?? null,
                'year_level' => $validated['year_level'] ?? null,
                'section' => $validated['section'] ?? null,
                'contact_number' => $validated['contact_number'] ?? null,
                'photo' => $photoPath,
                'community_service_hours_required' =>
                    $validated['community_service_hours_required'] ?? 0,
            ]);

            DB::commit();

            return redirect()
                ->route('students.index')
                ->with(
                    'success',
                    'Student account and student profile created successfully.'
                );
        } catch (\Throwable $e) {
            DB::rollBack();

            if ($photoPath) {
                Storage::disk('public')->delete($photoPath);
            }

            report($e);

            return back()
                ->withInput()
                ->with(
                    'error',
                    'Unable to create the student. Please check the form and try again.'
                );
        }
    }

    /**
     * Display a student.
     */
    public function show(Student $student): View
    {
        $student->load([
            'user',
            'borrowings',
            'penalties',
        ]);

        return view('students.show', compact('student'));
    }

    /**
     * Show the edit form.
     */
    public function edit(Student $student): View
    {
        $student->load('user');

        return view('students.edit', compact('student'));
    }

    /**
     * Update student and linked user account.
     */
    public function update(
        Request $request,
        Student $student
    ): RedirectResponse {
        $student->load('user');

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'student_id' => [
                'required',
                'string',
                'max:50',
                Rule::unique('students', 'student_id')
                    ->ignore($student->id),
                Rule::unique('users', 'student_id')
                    ->ignore(
                        $student->user?->user_id,
                        'user_id'
                    ),
            ],

            'tc_number' => [
                'nullable',
                'string',
                'max:50',
            ],

            'contact_number' => [
                'nullable',
                'string',
                'max:50',
            ],

            'email' => [
                'required',
                'email',
                'max:150',
                Rule::unique('users', 'email')
                    ->ignore(
                        $student->user?->user_id,
                        'user_id'
                    ),
            ],

            'course' => [
                'nullable',
                'string',
                'max:100',
            ],

            'year_level' => [
                'nullable',
                'string',
                'max:50',
            ],

            'section' => [
                'nullable',
                'string',
                'max:100',
            ],

            'community_service_hours_required' => [
                'nullable',
                'integer',
                'min:0',
                'max:10000',
            ],

            'photo' => [
                'nullable',
                'image',
                'mimes:jpeg,png,jpg,webp',
                'max:2048',
            ],

            'password' => [
                'nullable',
                'string',
                'min:8',
                'confirmed',
            ],
        ]);

        [$firstName, $lastName] = $this->splitName(
            $validated['name']
        );

        $oldPhoto = $student->photo;
        $newPhotoPath = null;

        DB::beginTransaction();

        try {
            /*
             * Update linked user account when available.
             */
            if ($student->user) {
                $userData = [
                    'student_id' => $validated['student_id'],
                    'contact_number' =>
                        $validated['contact_number'] ?? null,
                    'email' => $validated['email'],
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'year_level' =>
                        $validated['year_level'] ?? null,
                    'course' =>
                        $validated['course'] ?? null,
                ];

                if ($request->filled('password')) {
                    $userData['password_hash'] = Hash::make(
                        $validated['password']
                    );
                }

                $student->user->update($userData);
            }

            /*
             * Upload replacement photo.
             */
            if ($request->hasFile('photo')) {
                $newPhotoPath = $request->file('photo')->store(
                    'students/photos',
                    'public'
                );
            }

            $studentData = [
                'student_id' => $validated['student_id'],
                'tc_number' =>
                    $validated['tc_number'] ?? null,
                'course' =>
                    $validated['course'] ?? null,
                'year_level' =>
                    $validated['year_level'] ?? null,
                'section' =>
                    $validated['section'] ?? null,
                'contact_number' =>
                    $validated['contact_number'] ?? null,
                'community_service_hours_required' =>
                    $validated['community_service_hours_required'] ?? 0,
            ];

            if ($newPhotoPath) {
                $studentData['photo'] = $newPhotoPath;
            }

            $student->update($studentData);

            DB::commit();

            if ($newPhotoPath && $oldPhoto) {
                Storage::disk('public')->delete($oldPhoto);
            }

            return redirect()
                ->route('students.show', $student)
                ->with(
                    'success',
                    'Student information updated successfully.'
                );
        } catch (\Throwable $e) {
            DB::rollBack();

            if ($newPhotoPath) {
                Storage::disk('public')->delete($newPhotoPath);
            }

            report($e);

            return back()
                ->withInput()
                ->with(
                    'error',
                    'Unable to update the student.'
                );
        }
    }

    /**
     * Delete a student.
     */
    public function destroy(Student $student): RedirectResponse
    {
        $student->load([
            'user',
            'borrowings',
            'penalties',
        ]);

        /*
         * Do not allow deletion when there are active borrowings.
         */
        if (
            $student->borrowings()
                ->whereIn('status', [
                    'borrowed',
                    'overdue',
                ])
                ->exists()
        ) {
            return back()->with(
                'error',
                'This student cannot be deleted because they still have active or overdue borrowings.'
            );
        }

        /*
         * Keep penalty records safe.
         */
        if ($student->penalties()->exists()) {
            return back()->with(
                'error',
                'This student cannot be deleted because penalty records exist.'
            );
        }

        $photo = $student->photo;
        $user = $student->user;

        DB::beginTransaction();

        try {
            $student->delete();

            /*
             * Delete the linked student login account only.
             */
            if ($user && $user->role === 'student') {
                $user->delete();
            }

            DB::commit();

            if ($photo) {
                Storage::disk('public')->delete($photo);
            }

            return redirect()
                ->route('students.index')
                ->with(
                    'success',
                    'Student and linked student account deleted successfully.'
                );
        } catch (\Throwable $e) {
            DB::rollBack();

            report($e);

            return back()->with(
                'error',
                'Unable to delete the student.'
            );
        }
    }

    /**
     * Toggle the linked student's account status.
     */
    public function toggleStatus(Student $student): RedirectResponse
    {
        $student->load('user');

        if (!$student->user) {
            return back()->with(
                'error',
                'This student does not have a linked user account.'
            );
        }

        $student->user->update([
            'status' => $student->user->status === 'active'
                ? 'inactive'
                : 'active',
        ]);

        return back()->with(
            'success',
            'Student account status updated successfully.'
        );
    }

    /**
     * Generate a unique student barcode.
     */
    protected function generateUniqueBarcode(
        string $studentId
    ): string {
        $base = 'GMVCC-' . Str::upper(
            preg_replace(
                '/[^A-Za-z0-9]+/',
                '-',
                $studentId
            )
        );

        do {
            $barcode = $base . '-' . Str::upper(
                Str::random(6)
            );
        } while (
            Student::where('barcode', $barcode)->exists()
        );

        return $barcode;
    }

    /**
     * Split a complete name into first and last name.
     */
    protected function splitName(string $name): array
    {
        $name = trim(
            preg_replace('/\s+/', ' ', $name)
        );

        $parts = preg_split(
            '/\s+/',
            $name,
            -1,
            PREG_SPLIT_NO_EMPTY
        );

        if (count($parts) === 1) {
            return [$parts[0], ''];
        }

        $lastName = array_pop($parts);
        $firstName = implode(' ', $parts);

        return [$firstName, $lastName];
    }
}