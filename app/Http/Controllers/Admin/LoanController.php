<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LoanFilterRequest;
use App\Models\Loan;
use App\Services\LoanService;
use App\Services\ReturnService;
use DomainException;
use Illuminate\Support\Facades\Gate;

class LoanController extends Controller
{
    public function __construct(
        private LoanService $loanService,
        private ReturnService $returnService,
    ) {}

    public function index(LoanFilterRequest $request)
    {
        $status = $request->validated('status') ?? 'pending';

        $loans = Loan::with(['user', 'bookCopy.book'])
            ->where('status', $status)
            ->latest()
            ->paginate(10);

        return view('admin.loan.index', compact('loans', 'status'));
    }

    public function approve(Loan $loan)
    {
        Gate::authorize('approve', $loan);

        try {
            $this->loanService->approveLoan($loan);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Peminjaman berhasil disetujui.');
    }

    public function reject(Loan $loan)
    {
        Gate::authorize('reject', $loan);

        try {
            $this->loanService->rejectLoan($loan);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Peminjaman berhasil ditolak.');
    }

    public function return(Loan $loan)
    {
        Gate::authorize('returnBook', $loan);

        try {
            $this->returnService->processReturn($loan);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Buku berhasil dikembalikan.');
    }
}
