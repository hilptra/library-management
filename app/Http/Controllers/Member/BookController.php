<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Category;
use App\Models\Loan;
use App\Models\Review;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class BookController extends Controller
{
    public function index(Request $request)
    {
        $books = Book::withCatalogStats()
            ->filter($request->input('search'), (array) $request->input('categories', []))
            ->latest()
            ->paginate(10)
            ->appends($request->query());

        $categories = Category::orderBy('name')->get();
        $wishlistedBookIds = Auth::user()->wishlistedBooks()->pluck('books.id')->all();

        return view('member.book.index', compact('books', 'categories', 'wishlistedBookIds'));
    }

    public function show(Book $book)
    {
        $book->load('categories', 'copies', 'reviews.user');

        $totalCopies = $book->copies->count();
        $availableCount = $book->copies->where('status', 'available')->count();

        $hasReturnedLoan = Loan::where('user_id', Auth::id())
            ->where('status', 'returned')
            ->whereHas('bookCopy', fn($q) => $q->where('book_id', $book->id))
            ->exists();

        $myReview = Review::where('user_id', Auth::id())->where('book_id', $book->id)->first();
        $isWishlisted = Auth::user()->wishlistedBooks()->where('books.id', $book->id)->exists();

        $relatedBooks = Book::with(['categories', 'copies'])
            ->whereHas('categories', function ($q) use ($book) {
                $q->whereIn('categories.id', $book->categories->pluck('id'));
            })
            ->where('id', '!=', $book->id)
            ->take(3)
            ->get();

        return view('member.book.show', compact(
            'book', 'availableCount', 'totalCopies', 'hasReturnedLoan', 'myReview', 'isWishlisted', 'relatedBooks'
        ));
    }
}
