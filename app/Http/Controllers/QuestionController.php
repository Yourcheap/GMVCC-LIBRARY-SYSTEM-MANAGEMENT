<?php

namespace App\Http\Controllers;

use App\Models\Question;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class QuestionController extends Controller
{
    /**
     * Get the authenticated user or deny access.
     */
    private function currentUser(): User
    {
        $user = auth()->user();

        abort_unless($user, 401);

        return $user;
    }

    /**
     * Allow only active teacher accounts.
     */
    private function requireTeacher(): User
    {
        $user = $this->currentUser();

        abort_unless(
            strtolower(trim((string) $user->role)) === 'teacher',
            403,
            'This page is only available to teacher/faculty accounts.'
        );

        abort_unless(
            strtolower(trim((string) $user->status)) === 'active',
            403,
            'Your account is inactive. Please contact the librarian.'
        );

        return $user;
    }

    /**
     * Allow librarian, assistant, or administrator management access.
     */
    private function requireQuestionManager(): User
    {
        $user = $this->currentUser();

        abort_unless(
            in_array(
                strtolower(trim((string) $user->role)),
                ['librarian', 'admin', 'assistant'],
                true
            ),
            403,
            'You are not authorized to manage student questions.'
        );

        return $user;
    }

    /**
     * Existing student / question-manager index.
     */
    public function index(): View
    {
        $user = $this->currentUser();
        $role = strtolower(trim((string) $user->role));

        if (in_array($role, ['student', 'teacher'], true)) {
            $questions = Question::query()
                ->where('user_id', $user->user_id)
                ->latest('created_at')
                ->paginate(10);

            if ($role === 'teacher') {
                return view('teacher.questions', compact('questions'));
            }

            return view('questions.student-index', compact('questions'));
        }

        $this->requireQuestionManager();

        $questions = Question::query()
            ->with(['user', 'answeredBy'])
            ->latest('created_at')
            ->paginate(15);

        return view('questions.index', compact('questions'));
    }

    /**
     * Dedicated teacher Ask the Librarian page.
     */
    public function teacherIndex(): View
    {
        $teacher = $this->requireTeacher();

        $questions = Question::query()
            ->where('user_id', $teacher->user_id)
            ->with('answeredBy')
            ->latest('created_at')
            ->paginate(10);

        return view('teacher.questions', compact('questions'));
    }

    /**
     * Show the teacher's question submission form.
     */
    public function teacherCreate(): View
    {
        $this->requireTeacher();

        return view('teacher.questions-create');
    }

    /**
     * Submit a question from the teacher portal.
     */
    public function teacherStore(Request $request): RedirectResponse
    {
        $teacher = $this->requireTeacher();

        $validated = $request->validate([
            'category' => ['nullable', 'string', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:10000'],
            'attachment' => ['nullable', 'file', 'max:5120'],
        ]);

        $path = null;

        if ($request->hasFile('attachment')) {
            $path = $request->file('attachment')
                ->store('questions', 'public');
        }

        Question::create([
            'user_id' => $teacher->user_id,
            'category' => $validated['category'] ?? 'General',
            'subject' => $validated['subject'],
            'message' => $validated['message'],
            'attachment' => $path,
            'status' => 'New',
        ]);

        return redirect()
            ->route('teacher.questions')
            ->with('success', 'Your question has been sent to the librarian.');
    }

    /**
     * View a question belonging to the signed-in teacher.
     */
    public function teacherShow(Question $question): View
    {
        $teacher = $this->requireTeacher();

        abort_unless(
            (int) $question->user_id === (int) $teacher->user_id,
            403,
            'You may only view your own questions.'
        );

        $question->load('answeredBy');

        return view('teacher.questions-show', compact('question'));
    }

    /**
     * Existing generic question creation form.
     */
    public function create(): View
    {
        $user = $this->currentUser();

        abort_unless(
            in_array(
                strtolower(trim((string) $user->role)),
                ['student', 'teacher'],
                true
            ),
            403,
            'This form is only available to students and teachers.'
        );

        if (strtolower(trim((string) $user->role)) === 'teacher') {
            return view('teacher.questions-create');
        }

        return view('questions.create');
    }

    /**
     * Existing generic question submission.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $this->currentUser();

        abort_unless(
            in_array(
                strtolower(trim((string) $user->role)),
                ['student', 'teacher'],
                true
            ),
            403,
            'Only students and teachers can submit questions here.'
        );

        $validated = $request->validate([
            'category' => ['nullable', 'string', 'max:255'],
            'subject' => ['nullable', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:10000'],
            'attachment' => ['nullable', 'file', 'max:5120'],
        ]);

        $path = null;

        if ($request->hasFile('attachment')) {
            $path = $request->file('attachment')
                ->store('questions', 'public');
        }

        Question::create([
            'user_id' => $user->user_id,
            'category' => $validated['category'] ?? 'General',
            'subject' => $validated['subject'] ?? null,
            'message' => $validated['message'],
            'attachment' => $path,
            'status' => 'New',
        ]);

        $destination = strtolower(trim((string) $user->role)) === 'teacher'
            ? 'teacher.questions'
            : 'questions.index';

        return redirect()
            ->route($destination)
            ->with('success', 'Question sent to the librarian.');
    }

    /**
     * Existing question details page.
     */
    public function show(Question $question): View
    {
        $user = $this->currentUser();
        $role = strtolower(trim((string) $user->role));

        if (in_array($role, ['student', 'teacher'], true)) {
            abort_unless(
                (int) $question->user_id === (int) $user->user_id,
                403,
                'You may only view your own questions.'
            );

            $question->load('answeredBy');

            if ($role === 'teacher') {
                return view('teacher.questions-show', compact('question'));
            }
        } else {
            $this->requireQuestionManager();
        }

        $question->load(['user', 'answeredBy']);

        return view('questions.show', compact('question'));
    }

    /**
     * Librarian / manager edit form.
     */
    public function edit(Question $question): View
    {
        $this->requireQuestionManager();

        $question->load(['user', 'answeredBy']);

        return view('questions.edit', compact('question'));
    }

    /**
     * Librarian / manager updates a question's status or answer.
     */
    public function update(
        Request $request,
        Question $question
    ): RedirectResponse {
        $this->requireQuestionManager();

        $validated = $request->validate([
            'status' => [
                'required',
                'in:New,Open,Pending,Answered,Closed',
            ],
            'answer' => ['nullable', 'string', 'max:10000'],
        ]);

        $answer = trim((string) ($validated['answer'] ?? ''));

        $question->update([
            'status' => $validated['status'],
            'answer' => $answer !== '' ? $answer : $question->answer,
            'answered_at' => $answer !== ''
                ? now()
                : $question->answered_at,
            'answered_by' => $answer !== ''
                ? $this->currentUser()->user_id
                : $question->answered_by,
        ]);

        return redirect()
            ->route('questions.show', $question)
            ->with('success', 'Question updated successfully.');
    }

    /**
     * Delete a question.
     * Teachers and students can delete only their own unanswered questions.
     * Managers may delete questions from the management portal.
     */
    public function destroy(Question $question): RedirectResponse
    {
        $user = $this->currentUser();
        $role = strtolower(trim((string) $user->role));

        if (in_array($role, ['student', 'teacher'], true)) {
            abort_unless(
                (int) $question->user_id === (int) $user->user_id,
                403,
                'You may only delete your own questions.'
            );

            abort_if(
                !empty($question->answer),
                403,
                'A question that has been answered cannot be deleted here.'
            );
        } else {
            $this->requireQuestionManager();
        }

        if ($question->attachment) {
            Storage::disk('public')->delete($question->attachment);
        }

        $question->delete();

        $destination = $role === 'teacher'
            ? 'teacher.questions'
            : ($role === 'student' ? 'questions.index' : 'questions.index');

        return redirect()
            ->route($destination)
            ->with('success', 'Question deleted successfully.');
    }

    /**
     * Librarian / manager answers a question.
     */
    public function answer(
        Request $request,
        Question $question
    ): RedirectResponse {
        $this->requireQuestionManager();

        $validated = $request->validate([
            'answer' => ['required', 'string', 'max:10000'],
        ]);

        $question->update([
            'answer' => $validated['answer'],
            'status' => 'Answered',
            'answered_at' => now(),
            'answered_by' => $this->currentUser()->user_id,
        ]);

        return redirect()
            ->route('questions.show', $question)
            ->with('success', 'Answer sent successfully.');
    }
}