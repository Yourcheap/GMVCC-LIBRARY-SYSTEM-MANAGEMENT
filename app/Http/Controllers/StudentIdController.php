<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudentIdController extends Controller
{
    public function index(Request $request): View
    {
        $query = User::query()
            ->with('student')
            ->where('role', 'student')
            ->where('status', 'active');

        if ($request->filled('search')) {
            $search = trim($request->input('search'));

            $query->where(function ($q) use ($search) {
                $q->where('student_id', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('course', 'like', "%{$search}%")
                    ->orWhere('year_level', 'like', "%{$search}%");
            });
        }

        $students = $query
            ->orderBy('student_id')
            ->paginate(20)
            ->withQueryString();

        return view('student-ids.index', compact('students'));
    }

    public function show(User $student): View
    {
        abort_unless(
            $student->role === 'student',
            404
        );

        $student->load('student');

        return view('student-ids.show', compact('student'));
    }
}