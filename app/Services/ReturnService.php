<?php

namespace App\Services;

use App\Models\BookCopy;
use App\Models\Loan;
use App\Notifications\LoanStatusChanged;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ReturnService
{
    /**
     * Memproses pengembalian buku, menghitung denda, dan mengembalikan status eksemplar.
     *
     * @throws DomainException
     */
    public function processReturn(Loan $loan): Loan
    {
        try {
            $updatedLoan = DB::transaction(function () use ($loan) {
                $lockedLoan = Loan::whereKey($loan->id)->lockForUpdate()->firstOrFail();

                if ($lockedLoan->status !== 'borrowed') {
                    throw new DomainException('Peminjaman ini tidak dalam status dipinjam.');
                }

                $lockedCopy = BookCopy::whereKey($lockedLoan->book_copy_id)->lockForUpdate()->firstOrFail();

                $fine = $lockedLoan->calculateFine();

                $lockedLoan->update([
                    'status' => 'returned',
                    'return_date' => now(),
                    'fine_amount' => $fine,
                ]);

                $lockedCopy->update(['status' => 'available']);

                return $lockedLoan;
            });
        } catch (DomainException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::error('Kegagalan sistem saat memproses pengembalian buku.', [
                'loan_id' => $loan->id,
                'book_copy_id' => $loan->book_copy_id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }

        try {
            $updatedLoan->loadMissing(['user', 'bookCopy.book']);
            $updatedLoan->user->notify(new LoanStatusChanged($updatedLoan, 'returned'));
        } catch (Throwable $e) {
            Log::warning('Gagal mengirim notifikasi pengembalian buku.', [
                'loan_id' => $updatedLoan->id,
                'error' => $e->getMessage(),
            ]);
        }

        return $updatedLoan;
    }
}
