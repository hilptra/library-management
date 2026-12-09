<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class BookController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Book::with('categories', 'copies')
            ->withAvg('reviews', 'rating')
            ->withCount('reviews');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', '%'.$search.'%')
                    ->orWhere('author', 'like', '%'.$search.'%')
                    ->orWhere('isbn', 'like', '%'.$search.'%')
                    ->orWhere('publisher', 'like', '%'.$search.'%');
            });
        }

        if ($request->filled('categories')) {
            $query->whereHas('categories', function ($q) use ($request) {
                $q->whereIn('categories.id', $request->categories);
            });
        }

        $books = $query->latest()->paginate(10)->appends($request->query());
        $categories = Category::orderBy('name')->get();

        return view('admin.book.index', compact('books', 'categories'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $categories = Category::orderBy('name')->get();

        return view('admin.book.create', compact('categories'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validate = $request->validate([
            'title' => 'required|string|max:255',
            'author' => 'required|string|max:255',
            'isbn' => 'required|string|unique:books,isbn',
            'publisher' => 'nullable|string|max:255',
            'published_year' => 'required|integer|min:1900|max:'.date('Y'),
            'description' => 'nullable|string',
            'cover_image' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
            'categories' => 'nullable|array',
            'categories.*' => 'exists:categories,id',
        ]);

        if ($request->hasFile('cover_image')) {
            $validate['cover_image'] = $request->file('cover_image')->store('covers', 'public');
        }

        $book = Book::create($validate);

        if ($request->has('categories')) {
            $book->categories()->attach($request->categories);
        }

        return redirect()->route('books.index')->with('success', 'Buku berhasil ditambahkan');
    }

    /**
     * Display the specified resource.
     */
    public function show(Book $book)
    {
        $book->load(['categories', 'copies', 'reviews.user']);

        return view('admin.book.show', compact('book'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Book $book)
    {
        $categories = Category::orderBy('name')->get();
        $book->load('categories');

        return view('admin.book.edit', compact('book', 'categories'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Book $book)
    {
        $validate = $request->validate([
            'title' => 'required|string|max:255',
            'author' => 'required|string|max:255',
            'isbn' => 'required|string|unique:books,isbn,'.$book->id,
            'publisher' => 'nullable|string|max:255',
            'published_year' => 'required|integer|min:1900|max:'.date('Y'),
            'description' => 'nullable|string',
            'cover_image' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
            'categories' => 'nullable|array',
            'categories.*' => 'exists:categories,id',
        ]);

        if ($request->hasFile('cover_image')) {
            if ($book->cover_image) {
                Storage::disk('public')->delete($book->cover_image);
            }
            $validate['cover_image'] = $request->file('cover_image')->store('covers', 'public');
        }

        $book->update($validate);
        $book->categories()->sync($request->categories ?? []);

        return redirect()->route('books.index')->with('success', 'Buku berhasil diupdate');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Book $book)
    {
        if ($book->copies()->whereIn('status', ['borrowed', 'reserved'])->exists()
            || $book->copies()->whereHas('loans', fn ($q) => $q->whereIn('status', ['pending', 'borrowed']))->exists()) {
            return redirect()->route('books.index')->with('error', 'Buku tidak dapat dihapus karena masih ada eksemplar yang sedang dipinjam atau dipesan.');
        }

        if ($book->copies()->whereHas('loans')->exists()) {
            return redirect()->route('books.index')->with('error', 'Buku tidak dapat dihapus karena memiliki riwayat transaksi peminjaman.');
        }

        $coverImage = $book->cover_image;
        $book->delete();

        if ($coverImage) {
            Storage::disk('public')->delete($coverImage);
        }

        return redirect()->route('books.index')->with('success', 'Buku berhasil dihapus');
    }
}
