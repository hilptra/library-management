<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Loan;
use App\Models\Setting;
use App\Models\User;
use App\Services\LoanService;
use App\Services\ReturnService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class Phase3AConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    private function createBookWithCopies(int $count = 1): Book
    {
        $book = Book::create([
            'title' => 'Designing Data-Intensive Applications',
            'author' => 'Martin Kleppmann',
            'isbn' => '978-1449373320-'.uniqid(),
            'published_year' => 2017,
        ]);

        for ($i = 1; $i <= $count; $i++) {
            BookCopy::create([
                'book_id' => $book->id,
                'inventory_code' => 'DDIA-'.$book->id.'-0'.$i,
                'status' => 'available',
            ]);
        }

        return $book;
    }

    public function test_single_member_with_one_remaining_quota_cannot_borrow_two_books(): void
    {
        Setting::set('max_active_loans', 1);

        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $bookA = $this->createBookWithCopies(1);
        $bookB = $this->createBookWithCopies(1);

        $service = app(LoanService::class);
        $service->requestLoan($member, $bookA);

        $this->expectException(DomainException::class);
        $service->requestLoan($member, $bookB);
    }

    public function test_member_cannot_borrow_same_book_twice_even_with_multiple_copies(): void
    {
        Setting::set('max_active_loans', 5);

        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $book = $this->createBookWithCopies(2);

        $service = app(LoanService::class);
        $service->requestLoan($member, $book);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Anda masih memiliki peminjaman/pengajuan aktif untuk buku ini.');
        $service->requestLoan($member, $book);
    }

    public function test_two_members_competing_for_one_copy_only_one_succeeds(): void
    {
        $member1 = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $member2 = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $book = $this->createBookWithCopies(1);

        $service = app(LoanService::class);
        $loan = $service->requestLoan($member1, $book);

        $this->assertEquals('pending', $loan->status);
        $this->assertEquals('reserved', $book->copies()->first()->status);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Tidak ada eksemplar yang tersedia saat ini.');
        $service->requestLoan($member2, $book);
    }

    public function test_approve_and_cancel_cannot_both_succeed_on_same_loan(): void
    {
        Notification::fake();

        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $book = $this->createBookWithCopies(1);
        $service = app(LoanService::class);

        // Skenario 1: Approve terlebih dahulu, lalu cancel ditolak
        $loan1 = $service->requestLoan($member, $book);
        $service->approveLoan($loan1);

        try {
            $service->cancelLoan($loan1);
            $this->fail('Cancel seharusnya ditolak setelah approve');
        } catch (DomainException $e) {
            $this->assertSame('Tidak bisa membatalkan peminjaman yang sudah diproses', $e->getMessage());
        }
        $this->assertEquals('borrowed', $loan1->fresh()->status);
        $this->assertEquals('borrowed', $loan1->bookCopy->fresh()->status);

        // Skenario 2: Cancel terlebih dahulu pada buku lain, lalu approve ditolak
        $book2 = $this->createBookWithCopies(1);
        $loan2 = $service->requestLoan($member, $book2);
        $service->cancelLoan($loan2);

        try {
            $service->approveLoan($loan2);
            $this->fail('Approve seharusnya ditolak setelah cancel');
        } catch (DomainException $e) {
            $this->assertSame('Peminjaman ini sudah diproses sebelumnya.', $e->getMessage());
        }
        $this->assertEquals('cancelled', $loan2->fresh()->status);
        $this->assertEquals('available', $loan2->bookCopy->fresh()->status);
    }

    public function test_double_return_is_rejected_and_copy_remains_available(): void
    {
        Notification::fake();

        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $book = $this->createBookWithCopies(1);
        $loanService = app(LoanService::class);
        $returnService = app(ReturnService::class);

        $loan = $loanService->requestLoan($member, $book);
        $loanService->approveLoan($loan);

        $returnedLoan = $returnService->processReturn($loan);
        $this->assertEquals('returned', $returnedLoan->status);
        $this->assertEquals('available', $returnedLoan->bookCopy->fresh()->status);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Peminjaman ini tidak dalam status dipinjam.');
        $returnService->processReturn($loan);
    }

    public function test_notification_is_not_sent_when_transaction_rolls_back(): void
    {
        Notification::fake();

        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $book = $this->createBookWithCopies(1);
        $loanService = app(LoanService::class);
        $loan = $loanService->requestLoan($member, $book);

        BookCopy::updating(function () {
            throw new DomainException('Simulasi gagal update copy saat approve');
        });

        try {
            $loanService->approveLoan($loan);
            $this->fail('Seharusnya gagal dan rollback');
        } catch (DomainException $e) {
            $this->assertSame('Simulasi gagal update copy saat approve', $e->getMessage());
        } finally {
            BookCopy::flushEventListeners();
        }

        $this->assertEquals('pending', $loan->fresh()->status);
        Notification::assertNothingSent();
    }
}
