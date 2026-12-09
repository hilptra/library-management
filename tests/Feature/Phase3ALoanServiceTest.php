<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Loan;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\LoanStatusChanged;
use App\Services\LoanService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class Phase3ALoanServiceTest extends TestCase
{
    use RefreshDatabase;

    private function createBookWithCopies(int $copyCount = 1): Book
    {
        $book = Book::create([
            'title' => 'Clean Architecture',
            'author' => 'Robert C. Martin',
            'isbn' => '978-0134494166-'.uniqid(),
            'published_year' => 2017,
        ]);

        for ($i = 1; $i <= $copyCount; $i++) {
            BookCopy::create([
                'book_id' => $book->id,
                'inventory_code' => 'BOOK-'.$book->id.'-0'.$i,
                'status' => 'available',
            ]);
        }

        return $book;
    }

    public function test_member_can_request_loan_successfully(): void
    {
        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $book = $this->createBookWithCopies(1);

        $response = $this->actingAs($member)->post(route('member.loans.store', $book));

        $response->assertRedirect(route('member.books.show', $book));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('loans', [
            'user_id' => $member->id,
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('book_copies', [
            'book_id' => $book->id,
            'status' => 'reserved',
        ]);
    }

    public function test_member_cannot_borrow_unavailable_book(): void
    {
        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $book = $this->createBookWithCopies(0);

        $response = $this->actingAs($member)->post(route('member.loans.store', $book));

        $response->assertRedirect();
        $response->assertSessionHas('error', 'Tidak ada eksemplar yang tersedia saat ini.');
        $this->assertDatabaseCount('loans', 0);
    }

    public function test_member_cannot_exceed_max_active_loans(): void
    {
        Setting::set('max_active_loans', 1);

        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $book1 = $this->createBookWithCopies(1);
        $book2 = $this->createBookWithCopies(1);

        $this->actingAs($member)->post(route('member.loans.store', $book1))->assertSessionHas('success');

        $response = $this->actingAs($member)->post(route('member.loans.store', $book2));
        $response->assertSessionHas('error');
        $this->assertDatabaseCount('loans', 1);
    }

    public function test_two_members_cannot_borrow_same_single_copy(): void
    {
        $member1 = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $member2 = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $book = $this->createBookWithCopies(1);

        $this->actingAs($member1)->post(route('member.loans.store', $book))->assertSessionHas('success');

        $response2 = $this->actingAs($member2)->post(route('member.loans.store', $book));
        $response2->assertSessionHas('error', 'Tidak ada eksemplar yang tersedia saat ini.');
        $this->assertDatabaseCount('loans', 1);
    }

    public function test_admin_can_approve_and_reject_loan_with_consistent_copy_status(): void
    {
        Notification::fake();

        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $member1 = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $member2 = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $book = $this->createBookWithCopies(2);

        $loanService = app(LoanService::class);
        $loan1 = $loanService->requestLoan($member1, $book);
        $loan2 = $loanService->requestLoan($member2, $book);

        // Approve loan1
        $this->actingAs($admin)->patch(route('admin.loans.approve', $loan1))->assertSessionHas('success');
        $this->assertEquals('borrowed', $loan1->fresh()->status);
        $this->assertEquals('borrowed', $loan1->bookCopy->fresh()->status);
        Notification::assertSentTo($member1, LoanStatusChanged::class);

        // Reject loan2
        $this->actingAs($admin)->patch(route('admin.loans.reject', $loan2))->assertSessionHas('success');
        $this->assertEquals('rejected', $loan2->fresh()->status);
        $this->assertEquals('available', $loan2->bookCopy->fresh()->status);
        Notification::assertSentTo($member2, LoanStatusChanged::class);
    }

    public function test_return_book_calculates_fine_prevents_double_return_and_restores_copy(): void
    {
        Notification::fake();
        Setting::set('fine_per_day', 1000);

        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $book = $this->createBookWithCopies(1);
        $copy = $book->copies()->first();

        $loan = Loan::create([
            'user_id' => $member->id,
            'book_copy_id' => $copy->id,
            'status' => 'borrowed',
            'loan_date' => now()->subDays(10),
            'due_date' => now()->subDays(3),
        ]);
        $copy->update(['status' => 'borrowed']);

        // Pengembalian pertama berhasil
        $this->actingAs($admin)->patch(route('admin.loans.return', $loan))->assertSessionHas('success');
        $loan->refresh();
        $this->assertEquals('returned', $loan->status);
        $this->assertEquals(3000.0, (float) $loan->fine_amount);
        $this->assertEquals('available', $copy->fresh()->status);
        Notification::assertSentTo($member, LoanStatusChanged::class);

        // Pengembalian ganda ditolak
        $secondResponse = $this->actingAs($admin)->patch(route('admin.loans.return', $loan));
        $secondResponse->assertSessionHas('error', 'Peminjaman ini tidak dalam status dipinjam.');
    }

    public function test_transaction_rolls_back_when_copy_update_fails(): void
    {
        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $book = $this->createBookWithCopies(1);
        $copy = $book->copies()->first();

        // Paksa kegagalan saat BookCopy::updating berjalan di dalam DB::transaction
        BookCopy::updating(function () {
            throw new DomainException('Simulasi kegagalan DB');
        });

        try {
            app(LoanService::class)->requestLoan($member, $book);
            $this->fail('Seharusnya melempar DomainException');
        } catch (DomainException $e) {
            $this->assertSame('Simulasi kegagalan DB', $e->getMessage());
        } finally {
            BookCopy::flushEventListeners();
        }

        // Pastikan Loan ikut ter-rollback dan status BookCopy tetap available
        $this->assertDatabaseCount('loans', 0);
        $this->assertEquals('available', $copy->fresh()->status);
    }

    public function test_member_cannot_execute_admin_loan_actions(): void
    {
        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $book = $this->createBookWithCopies(1);
        $loan = app(LoanService::class)->requestLoan($member, $book);

        $this->actingAs($member)->patch(route('admin.loans.approve', $loan))->assertStatus(403);
        $this->actingAs($member)->patch(route('admin.loans.reject', $loan))->assertStatus(403);
        $this->actingAs($member)->patch(route('admin.loans.return', $loan))->assertStatus(403);
    }
}
