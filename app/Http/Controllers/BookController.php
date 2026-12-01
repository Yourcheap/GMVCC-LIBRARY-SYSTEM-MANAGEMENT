<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\BookCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class BookController extends Controller
{
    /**
     * Display the book collection.
     *
     * All authenticated library users may view books.
     * Only admin and librarian may manage books.
     */
    public function index(Request $request): View
    {
        $query = Book::query()
            ->with('category');

        if ($request->filled('search')) {
            $search = trim($request->input('search'));

            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('author', 'like', "%{$search}%")
                    ->orWhere('isbn', 'like', "%{$search}%")
                    ->orWhere('accession_number', 'like', "%{$search}%");
            });
        }

        if ($request->filled('category_id')) {
            $query->where(
                'category_id',
                $request->input('category_id')
            );
        }

        if ($request->filled('status')) {
            $query->where(
                'status',
                $request->input('status')
            );
        }

        if ($request->filled('material_type')) {
            $query->where(
                'material_type',
                $request->input('material_type')
            );
        }

        if ($request->input('availability') === 'available') {
            $query->where('available_copies', '>', 0);
        }

        if ($request->input('availability') === 'unavailable') {
            $query->where('available_copies', '<=', 0);
        }

        $books = $query
            ->orderBy('title')
            ->paginate(20)
            ->withQueryString();

        $categories = BookCategory::query()
            ->orderBy('name')
            ->get();

        $materialTypes = Book::query()
            ->whereNotNull('material_type')
            ->where('material_type', '!=', '')
            ->select('material_type')
            ->distinct()
            ->orderBy('material_type')
            ->pluck('material_type');

        return view(
            'books.index',
            compact(
                'books',
                'categories',
                'materialTypes'
            )
        );
    }


    /**
     * Show the Add Book form.
     *
     * Only admin and librarian may add books.
     */
    public function create(): View
    {
        $this->authorizeBookManagement();

        $categories = BookCategory::query()
            ->orderBy('display_order')
            ->orderBy('name')
            ->get();

        return view(
            'books.create',
            compact('categories')
        );
    }


    /**
     * Store a new book.
     *
     * Only admin and librarian may add books.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorizeBookManagement();

        $validated = $request->validate([
            'accession_number' => [
                'required',
                'string',
                'max:50',
                'unique:books,accession_number',
            ],

            'isbn' => [
                'nullable',
                'string',
                'max:20',
            ],

            'title' => [
                'required',
                'string',
                'max:255',
            ],

            'author' => [
                'nullable',
                'string',
                'max:255',
            ],

            'publisher' => [
                'nullable',
                'string',
                'max:150',
            ],

            'publication_year' => [
                'nullable',
                'integer',
                'min:1000',
                'max:' . (date('Y') + 1),
            ],

            'category_id' => [
                'required',
                'integer',
                'exists:categories,category_id',
            ],

            'material_type' => [
                'nullable',
                'in:Book,Magazine,Newspaper,Thesis,Capstone Project,Reference Material,Fiction,Non-fiction,Textbook,Filipiniana,Government Publication,Audio-visual Material,Other',
            ],

            'shelf_id' => [
                'nullable',
                'integer',
                'min:1',
            ],

            'total_copies' => [
                'required',
                'integer',
                'min:1',
            ],

            'available_copies' => [
                'required',
                'integer',
                'min:0',
            ],

            'description' => [
                'nullable',
                'string',
            ],

            'cover_image' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],

            'status' => [
                'required',
                'in:available,unavailable,archived',
            ],
        ]);

        if (
            (int) $validated['available_copies']
            > (int) $validated['total_copies']
        ) {
            return back()
                ->withInput()
                ->withErrors([
                    'available_copies' =>
                        'Available copies cannot be greater than the total quantity.',
                ]);
        }

        $coverImage = 'default-book.png';

        if ($request->hasFile('cover_image')) {
            $coverImage = $request
                ->file('cover_image')
                ->store('books', 'public');
        }

        $book = Book::create([
            'accession_number' => trim(
                $validated['accession_number']
            ),

            'isbn' => isset($validated['isbn'])
                ? trim($validated['isbn'])
                : null,

            'title' => trim($validated['title']),

            'author' => isset($validated['author'])
                ? trim($validated['author'])
                : null,

            'publisher' => isset($validated['publisher'])
                ? trim($validated['publisher'])
                : null,

            'publication_year' =>
                $validated['publication_year'] ?? null,

            'category_id' =>
                $validated['category_id'],

            'material_type' =>
                $validated['material_type'] ?? null,

            'shelf_id' =>
                $validated['shelf_id'] ?? null,

            'total_copies' =>
                $validated['total_copies'],

            'available_copies' =>
                $validated['available_copies'],

            'description' =>
                $validated['description'] ?? null,

            'cover_image' =>
                $coverImage,

            'status' =>
                $validated['status'],
        ]);

        return redirect()
            ->route('books.show', $book)
            ->with(
                'success',
                'Book added to the library collection successfully.'
            );
    }


    /**
     * Display a single book.
     *
     * All authenticated library users may view books.
     */
    public function show(Book $book): View
    {
        $book->load('category');

        return view(
            'books.show',
            compact('book')
        );
    }


    /**
     * Show the Edit Book form.
     *
     * Only admin and librarian may edit books.
     */
    public function edit(Book $book): View
    {
        $this->authorizeBookManagement();

        $categories = BookCategory::query()
            ->orderBy('display_order')
            ->orderBy('name')
            ->get();

        return view(
            'books.edit',
            compact('book', 'categories')
        );
    }


    /**
     * Update a book.
     *
     * Only admin and librarian may edit books.
     */
    public function update(
        Request $request,
        Book $book
    ): RedirectResponse {

        $this->authorizeBookManagement();

        $validated = $request->validate([
            'accession_number' => [
                'required',
                'string',
                'max:50',
                'unique:books,accession_number,' .
                $book->book_id .
                ',book_id',
            ],

            'isbn' => [
                'nullable',
                'string',
                'max:20',
            ],

            'title' => [
                'required',
                'string',
                'max:255',
            ],

            'author' => [
                'nullable',
                'string',
                'max:255',
            ],

            'publisher' => [
                'nullable',
                'string',
                'max:150',
            ],

            'publication_year' => [
                'nullable',
                'integer',
                'min:1000',
                'max:' . (date('Y') + 1),
            ],

            'category_id' => [
                'required',
                'integer',
                'exists:categories,category_id',
            ],

            'material_type' => [
                'nullable',
                'in:Book,Magazine,Newspaper,Thesis,Capstone Project,Reference Material,Fiction,Non-fiction,Textbook,Filipiniana,Government Publication,Audio-visual Material,Other',
            ],

            'shelf_id' => [
                'nullable',
                'integer',
                'min:1',
            ],

            'total_copies' => [
                'required',
                'integer',
                'min:1',
            ],

            'available_copies' => [
                'required',
                'integer',
                'min:0',
            ],

            'description' => [
                'nullable',
                'string',
            ],

            'cover_image' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],

            'status' => [
                'required',
                'in:available,unavailable,archived',
            ],
        ]);

        if (
            (int) $validated['available_copies']
            > (int) $validated['total_copies']
        ) {
            return back()
                ->withInput()
                ->withErrors([
                    'available_copies' =>
                        'Available copies cannot be greater than the total quantity.',
                ]);
        }

        $book->accession_number =
            trim($validated['accession_number']);

        $book->isbn =
            isset($validated['isbn'])
                ? trim($validated['isbn'])
                : null;

        $book->title =
            trim($validated['title']);

        $book->author =
            isset($validated['author'])
                ? trim($validated['author'])
                : null;

        $book->publisher =
            isset($validated['publisher'])
                ? trim($validated['publisher'])
                : null;

        $book->publication_year =
            $validated['publication_year'] ?? null;

        $book->category_id =
            $validated['category_id'];

        $book->material_type =
            $validated['material_type'] ?? null;

        $book->shelf_id =
            $validated['shelf_id'] ?? null;

        $book->total_copies =
            $validated['total_copies'];

        $book->available_copies =
            $validated['available_copies'];

        $book->description =
            $validated['description'] ?? null;

        $book->status =
            $validated['status'];

        if ($request->hasFile('cover_image')) {

            if (
                $book->cover_image
                && $book->cover_image !== 'default-book.png'
            ) {
                Storage::disk('public')
                    ->delete($book->cover_image);
            }

            $book->cover_image = $request
                ->file('cover_image')
                ->store('books', 'public');
        }

        $book->save();

        return redirect()
            ->route('books.show', $book)
            ->with(
                'success',
                'Book information updated successfully.'
            );
    }


    /**
     * Archive a book instead of physically deleting it.
     *
     * Only admin and librarian may archive books.
     */
    public function destroy(Book $book): RedirectResponse
    {
        $this->authorizeBookManagement();

        $book->update([
            'status' => 'archived',
        ]);

        return redirect()
            ->route('books.index')
            ->with(
                'success',
                'Book archived successfully.'
            );
    }


    /**
     * Allow only administrators and librarians
     * to create, edit, update, or archive books.
     */
    private function authorizeBookManagement(): void
    {
        $user = auth()->user();

        abort_unless(
            $user
            && in_array(
                $user->role,
                ['admin', 'librarian'],
                true
            ),
            403,
            'Only administrators and librarians are allowed to manage books.'
        );
    }
}