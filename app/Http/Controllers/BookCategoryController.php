<?php

namespace App\Http\Controllers;

use App\Models\BookCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BookCategoryController extends Controller
{
    /**
     * Display all book categories.
     *
     * Supports searching and filtering by status.
     */
    public function index(Request $request): View
    {
        $query = BookCategory::query();

        if ($request->filled('search')) {
            $search = trim($request->input('search'));

            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $categories = $query
            ->orderBy('display_order')
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('book-categories.index', compact('categories'));
    }

    /**
     * Show the create category form.
     */
    public function create(): View
    {
        return view('book-categories.create');
    }

    /**
     * Store a new category.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
            ],

            'description' => [
                'nullable',
                'string',
                'max:1000',
            ],

            'color' => [
                'nullable',
                'string',
                'max:20',
                'regex:/^#[0-9A-Fa-f]{6}$/',
            ],

            'display_order' => [
                'nullable',
                'integer',
                'min:0',
                'max:9999',
            ],

            'status' => [
                'nullable',
                Rule::in(['published', 'unpublished', 'archived']),
            ],

            'is_published' => [
                'sometimes',
                'boolean',
            ],
        ]);

        // Prefer the explicit status value when provided.
        // Otherwise, convert the publication checkbox into a status.
        $status = $this->resolveStatus($request, $validated, 'unpublished');

        BookCategory::create([
            'name' => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'color' => $validated['color'] ?? '#0b4f8a',
            'display_order' => $validated['display_order'] ?? 0,
            'status' => $status,
            'created_by' => auth()->id(),
        ]);

        return redirect()
            ->route('book-categories.index')
            ->with('success', 'Book category created successfully.');
    }

    /**
     * Display a category.
     */
    public function show(BookCategory $bookCategory): View
    {
        $bookCategory->load('books');

        return view('book-categories.show', compact('bookCategory'));
    }

    /**
     * Show the edit category form.
     */
    public function edit(BookCategory $bookCategory): View
    {
        return view('book-categories.edit', compact('bookCategory'));
    }

    /**
     * Update an existing category.
     */
    public function update(
        Request $request,
        BookCategory $bookCategory
    ): RedirectResponse {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
            ],

            'description' => [
                'nullable',
                'string',
                'max:1000',
            ],

            'color' => [
                'nullable',
                'string',
                'max:20',
                'regex:/^#[0-9A-Fa-f]{6}$/',
            ],

            'display_order' => [
                'nullable',
                'integer',
                'min:0',
                'max:9999',
            ],

            'status' => [
                'nullable',
                Rule::in(['published', 'unpublished', 'archived']),
            ],

            'is_published' => [
                'sometimes',
                'boolean',
            ],
        ]);

        $status = $this->resolveStatus(
            $request,
            $validated,
            $bookCategory->status ?? 'unpublished'
        );

        $bookCategory->update([
            'name' => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'color' => $validated['color'] ?? '#0b4f8a',
            'display_order' => $validated['display_order'] ?? 0,
            'status' => $status,
        ]);

        return redirect()
            ->route('book-categories.index')
            ->with('success', 'Book category updated successfully.');
    }

    /**
     * Resolve publication status from the form.
     *
     * If the request includes a valid explicit status, use it.
     * Otherwise, interpret is_published as the publication checkbox.
     */
    private function resolveStatus(
        Request $request,
        array $validated,
        string $default = 'unpublished'
    ): string {
        if (
            isset($validated['status']) &&
            in_array(
                $validated['status'],
                ['published', 'unpublished', 'archived'],
                true
            )
        ) {
            return $validated['status'];
        }

        if ($request->exists('is_published')) {
            return $request->boolean('is_published')
                ? 'published'
                : 'unpublished';
        }

        return in_array(
            $default,
            ['published', 'unpublished', 'archived'],
            true
        ) ? $default : 'unpublished';
    }

    /**
     * Archive a category instead of permanently deleting it,
     * preserving existing book records.
     */
    public function destroy(BookCategory $bookCategory): RedirectResponse
    {
        $bookCategory->update([
            'status' => 'archived',
        ]);

        return redirect()
            ->route('book-categories.index')
            ->with('success', 'Book category archived successfully.');
    }
}
