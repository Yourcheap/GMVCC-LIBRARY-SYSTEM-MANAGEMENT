<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\BookCategory;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CatalogController extends Controller
{
    /**
     * Display the public library catalog.
     */
    public function index(Request $request): View
    {
        // Only show books that are available or unavailable.
        // Archived books are excluded from the public catalog.
        $query = Book::query()
            ->with('category')
            ->whereIn('status', ['available', 'unavailable']);

        /*
         * Search by title, author, ISBN, or accession number.
         */
        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));

            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('author', 'like', "%{$search}%")
                    ->orWhere('isbn', 'like', "%{$search}%")
                    ->orWhere('accession_number', 'like', "%{$search}%");
            });
        }

        /*
         * Filter by category.
         * The catalog form should submit category_id.
         */
        if ($request->filled('category_id')) {
            $query->where(
                'category_id',
                $request->input('category_id')
            );
        }

        /*
         * Filter by material type.
         */
        if ($request->filled('material_type')) {
            $query->where(
                'material_type',
                $request->input('material_type')
            );
        }

        /*
         * Get published categories from the existing
         * book_categories table through the BookCategory model.
         */
        $categories = BookCategory::query()
            ->where('status', 'published')
            ->orderBy('display_order')
            ->get();

        /*
         * Get the material types currently stored in the books table.
         */
        $materialTypes = Book::query()
            ->whereIn('status', ['available', 'unavailable'])
            ->whereNotNull('material_type')
            ->where('material_type', '!=', '')
            ->select('material_type')
            ->distinct()
            ->orderBy('material_type')
            ->pluck('material_type');

        /*
         * Paginate results and preserve search/filter parameters.
         */
        $books = $query
            ->orderBy('title')
            ->paginate(12)
            ->withQueryString();

        return view('catalog.index', compact(
            'books',
            'categories',
            'materialTypes'
        ));
    }

    /**
     * Display an individual book in the public catalog.
     */
    public function show(Book $book): View
    {
        // Prevent archived books from being viewed publicly.
        abort_if(
            strtolower((string) $book->status) === 'archived',
            404
        );

        // Only expose non-archived books in the public catalog.
        abort_unless(
            in_array(
                strtolower((string) $book->status),
                ['available', 'unavailable'],
                true
            ),
            404
        );

        // Load the related category.
        $book->load('category');

        return view('catalog.show', compact('book'));
    }
}