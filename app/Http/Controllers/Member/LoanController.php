<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Loan;
use App\Services\LoanService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class LoanController extends Controller
{
    public function __construct(
        private LoanService $loanService,
    ) {}

    public function index()
    {
        $loans = Loan::with('bookCopy.book')
            ->where('user_id', Auth::id())
            ->latest()
            ->paginate(10);

        return view('member.loan.index', compact('loans'));
    }

    public function store(Request $request, Book $book)
    {
        try {
            $this->loanService->requestLoan(Auth::user(), $book);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('member.books.show', $book)->with('success', 'Pengajuan peminjaman berhasil dikirim, menunggu persetujuan admin.');
    }

    public function cancel(Loan $loan)
    {
        Gate::authorize('cancel', $loan);

        try {
            $this->loanService->cancelLoan($loan);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Peminjaman berhasil dibatalkan');
    }
}
