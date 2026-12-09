<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Loan;
use App\Models\Setting;
use App\Notifications\LoanStatusChanged;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LoanController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::in(['pending', 'borrowed', 'returned', 'rejected', 'cancelled'])],
        ]);

        $status = $validated['status'] ?? 'pending';

        $loans = Loan::with(['user', 'bookCopy.book'])
            ->where('status', $status)
            ->latest()
            ->paginate(10);

        return view('admin.loan.index', compact('loans', 'status'));
    }

    public function approve(Loan $loan)
    {
        if ($loan->status !== 'pending') {
            return back()->with('error', 'Peminjaman ini sudah diproses sebelumnya.');
        }

        $loanDurationDays = (int) Setting::get('loan_duration_days', 7);

        DB::transaction(function () use ($loan, $loanDurationDays) {
            $loan->update([
                'status' => 'borrowed',
                'loan_date' => now(),
                'due_date' => now()->addDays($loanDurationDays),
            ]);

            $loan->bookCopy->update(['status' => 'borrowed']);
        });

        $loan->user->notify(new LoanStatusChanged($loan, 'approved'));

        return back()->with('success', 'Peminjaman berhasil disetujui.');
    }

    public function reject(Loan $loan)
    {
        if ($loan->status !== 'pending') {
            return back()->with('error', 'Peminjaman ini sudah diproses sebelumnya.');
        }

        DB::transaction(function () use ($loan) {
            $loan->update(['status' => 'rejected']);
            $loan->bookCopy->update(['status' => 'available']);
        });

        $loan->user->notify(new LoanStatusChanged($loan, 'rejected'));

        return back()->with('success', 'Peminjaman berhasil ditolak.');
    }

    public function return(Loan $loan)
    {
        if ($loan->status !== 'borrowed') {
            return back()->with('error', 'Peminjaman ini tidak dalam status dipinjam.');
        }

        DB::transaction(function () use ($loan) {
            $fine = $loan->calculateFine();

            $loan->update([
                'status' => 'returned',
                'return_date' => now(),
                'fine_amount' => $fine,
            ]);

            $loan->bookCopy->update(['status' => 'available']);
        });

        $loan->user->notify(new LoanStatusChanged($loan, 'returned'));

        return back()->with('success', 'Buku berhasil dikembalikan.');
    }
}
