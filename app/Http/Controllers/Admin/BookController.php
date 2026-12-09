<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreBookRequest;
use App\Http\Requests\Admin\UpdateBookRequest;
use App\Models\Book;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class BookController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $books = Book::withCatalogStats()
            ->filter($request->input('search'), (array) $request->input('categories', []), includeIsbn: true)
            ->latest()
            ->paginate(10)
            ->appends($request->query());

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

    private function storeCoverImage(Request $request): ?string
    {
        if (! $request->hasFile('cover_image')) {
            return null;
        }

        $path = $request->file('cover_image')->store('covers', 'public');

        if ($path === false || $path === '') {
            Log::error('Gagal mengunggah file cover buku ke storage public.', [
                'actor_id' => Auth::id(),
            ]);

            throw new RuntimeException('Gagal mengunggah file cover buku.');
        }

        return $path;
    }

    private function deleteCoverSafely(?string $path, int $bookId, string $context): void
    {
        if (! $path) {
            return;
        }

        try {
            $deleted = Storage::disk('public')->delete($path);

            if (! $deleted) {
                Log::warning("Gagal menghapus file cover saat {$context}.", [
                    'book_id' => $bookId,
                    'cover' => $path,
                ]);
            }
        } catch (Throwable $e) {
            Log::warning("Gagal menghapus file cover saat {$context}.", [
                'book_id' => $bookId,
                'cover' => $path,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreBookRequest $request)
    {
        $data = Arr::except($request->validated(), ['categories', 'cover_image']);

        try {
            $newCoverPath = $this->storeCoverImage($request);
        } catch (RuntimeException) {
            return back()->withInput()->with('error', 'Gagal mengunggah file cover buku. Silakan coba lagi.');
        }

        if ($newCoverPath !== null) {
            $data['cover_image'] = $newCoverPath;
        }

        try {
            DB::transaction(function () use ($data, $request) {
                $book = Book::create($data);

                if ($request->has('categories')) {
                    $book->categories()->attach($request->categories);
                }
            });
        } catch (Throwable $e) {
            if ($newCoverPath !== null) {
                $this->deleteCoverSafely($newCoverPath, 0, 'rollback tambah buku');
            }

            Log::error('Gagal menyimpan buku baru.', [
                'actor_id' => Auth::id(),
                'error' => $e->getMessage(),
            ]);

            throw $e;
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
    public function update(UpdateBookRequest $request, Book $book)
    {
        $data = Arr::except($request->validated(), ['categories', 'cover_image']);
        $oldCoverPath = $book->cover_image;

        try {
            $newCoverPath = $this->storeCoverImage($request);
        } catch (RuntimeException) {
            return back()->withInput()->with('error', 'Gagal mengunggah file cover buku. Silakan coba lagi.');
        }

        if ($newCoverPath !== null) {
            $data['cover_image'] = $newCoverPath;
        }

        try {
            DB::transaction(function () use ($book, $data, $request) {
                $book->update($data);
                $book->categories()->sync($request->categories ?? []);
            });
        } catch (Throwable $e) {
            if ($newCoverPath !== null) {
                $this->deleteCoverSafely($newCoverPath, $book->id, 'rollback update buku');
            }

            Log::error('Gagal memperbarui data buku.', [
                'book_id' => $book->id,
                'actor_id' => Auth::id(),
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }

        if ($newCoverPath !== null && $oldCoverPath) {
            $this->deleteCoverSafely($oldCoverPath, $book->id, 'update buku');
        }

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
        $bookId = $book->id;

        DB::transaction(function () use ($book) {
            $book->delete();
        });

        $this->deleteCoverSafely($coverImage, $bookId, 'penghapusan buku');

        Log::info('Buku dihapus oleh admin.', [
            'book_id' => $bookId,
            'actor_id' => Auth::id(),
        ]);

        return redirect()->route('books.index')->with('success', 'Buku berhasil dihapus');
    }
}
