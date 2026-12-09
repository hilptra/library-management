<?php

namespace App\Services;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Loan;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\LoanStatusChanged;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class LoanService
{
    /**
     * Mengajukan peminjaman buku oleh member.
     *
     * @throws DomainException
     */
    public function requestLoan(User $user, Book $book): Loan
    {
        try {
            return DB::transaction(function () use ($user, $book) {
                // Kunci baris User agar pemeriksaan kuota dan duplikasi dari member yang sama ter-serialisasi
                $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

                if ($lockedUser->status === 'suspended') {
                    throw new DomainException('Akun Anda sedang ditangguhkan. Silakan hubungi Pustakawan.');
                }

                $existingLoan = Loan::where('user_id', $lockedUser->id)
                    ->active()
                    ->whereHas('bookCopy', function ($query) use ($book) {
                        $query->where('book_id', $book->id);
                    })
                    ->exists();

                if ($existingLoan) {
                    throw new DomainException('Anda masih memiliki peminjaman/pengajuan aktif untuk buku ini.');
                }

                $activeLoansCount = Loan::where('user_id', $lockedUser->id)
                    ->active()
                    ->count();

                $maxActiveLoans = (int) Setting::get('max_active_loans', 3);

                if ($activeLoansCount >= $maxActiveLoans) {
                    throw new DomainException('Anda sudah mencapai batas maksimum peminjaman. '.$maxActiveLoans.' buku yang dipinjam atau diajukan.');
                }

                $availableCopy = $book->copies()
                    ->available()
                    ->lockForUpdate()
                    ->first();

                if (! $availableCopy) {
                    throw new DomainException('Tidak ada eksemplar yang tersedia saat ini.');
                }

                $loan = Loan::create([
                    'user_id' => $lockedUser->id,
                    'book_copy_id' => $availableCopy->id,
                    'status' => 'pending',
                ]);

                $availableCopy->update(['status' => 'reserved']);

                return $loan;
            });
        } catch (DomainException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::error('Kegagalan sistem saat pengajuan peminjaman.', [
                'user_id' => $user->id,
                'book_id' => $book->id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Membatalkan pengajuan peminjaman yang masih berstatus pending.
     *
     * @throws DomainException
     */
    public function cancelLoan(Loan $loan): Loan
    {
        return DB::transaction(function () use ($loan) {
            $lockedLoan = Loan::whereKey($loan->id)->lockForUpdate()->firstOrFail();

            if ($lockedLoan->status !== 'pending') {
                throw new DomainException('Tidak bisa membatalkan peminjaman yang sudah diproses');
            }

            $lockedCopy = BookCopy::whereKey($lockedLoan->book_copy_id)->lockForUpdate()->firstOrFail();

            $lockedLoan->update(['status' => 'cancelled']);
            $lockedCopy->update(['status' => 'available']);

            return $lockedLoan;
        });
    }

    /**
     * Menyetujui pengajuan peminjaman oleh admin.
     *
     * @throws DomainException
     */
    public function approveLoan(Loan $loan): Loan
    {
        $loanDurationDays = (int) Setting::get('loan_duration_days', 7);

        $updatedLoan = DB::transaction(function () use ($loan, $loanDurationDays) {
            $lockedLoan = Loan::whereKey($loan->id)->lockForUpdate()->firstOrFail();

            if ($lockedLoan->status !== 'pending') {
                throw new DomainException('Peminjaman ini sudah diproses sebelumnya.');
            }

            $lockedCopy = BookCopy::whereKey($lockedLoan->book_copy_id)->lockForUpdate()->firstOrFail();

            $lockedLoan->update([
                'status' => 'borrowed',
                'loan_date' => now(),
                'due_date' => now()->addDays($loanDurationDays),
            ]);

            $lockedCopy->update(['status' => 'borrowed']);

            return $lockedLoan;
        });

        $this->notifySafely($updatedLoan, 'approved');

        return $updatedLoan;
    }

    /**
     * Menolak pengajuan peminjaman oleh admin.
     *
     * @throws DomainException
     */
    public function rejectLoan(Loan $loan): Loan
    {
        $updatedLoan = DB::transaction(function () use ($loan) {
            $lockedLoan = Loan::whereKey($loan->id)->lockForUpdate()->firstOrFail();

            if ($lockedLoan->status !== 'pending') {
                throw new DomainException('Peminjaman ini sudah diproses sebelumnya.');
            }

            $lockedCopy = BookCopy::whereKey($lockedLoan->book_copy_id)->lockForUpdate()->firstOrFail();

            $lockedLoan->update(['status' => 'rejected']);
            $lockedCopy->update(['status' => 'available']);

            return $lockedLoan;
        });

        $this->notifySafely($updatedLoan, 'rejected');

        return $updatedLoan;
    }

    private function notifySafely(Loan $loan, string $action): void
    {
        try {
            $loan->loadMissing(['user', 'bookCopy.book']);
            $loan->user->notify(new LoanStatusChanged($loan, $action));
        } catch (Throwable $e) {
            Log::warning('Gagal mengirim notifikasi status peminjaman.', [
                'loan_id' => $loan->id,
                'action' => $action,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
