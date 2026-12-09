<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Category;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class Phase3BArchitectureTest extends TestCase
{
    use RefreshDatabase;

    public function test_form_request_validation_on_book_and_category(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $this->actingAs($admin)
            ->post(route('books.store'), [])
            ->assertSessionHasErrors(['title', 'author', 'isbn', 'published_year']);

        $this->actingAs($admin)
            ->post(route('categories.store'), ['name' => ''])
            ->assertSessionHasErrors(['name']);
    }

    public function test_member_cannot_cancel_another_members_loan(): void
    {
        $owner = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $otherMember = User::factory()->create(['role' => 'member', 'status' => 'active']);

        $book = Book::create([
            'title' => 'Refactoring',
            'author' => 'Martin Fowler',
            'isbn' => '978-0134757599',
            'published_year' => 2018,
        ]);
        $copy = BookCopy::create([
            'book_id' => $book->id,
            'inventory_code' => 'REF-01',
            'status' => 'reserved',
        ]);
        $loan = Loan::create([
            'user_id' => $owner->id,
            'book_copy_id' => $copy->id,
            'status' => 'pending',
        ]);

        $this->actingAs($otherMember)
            ->patch(route('member.loans.cancel', $loan))
            ->assertStatus(403);
    }

    public function test_eloquent_query_scopes_return_expected_records(): void
    {
        $activeMember = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $suspendedMember = User::factory()->create(['role' => 'member', 'status' => 'suspended']);
        User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $this->assertEquals(2, User::members()->count());
        $this->assertEquals(1, User::members()->active()->count());

        $cat = Category::create(['name' => 'Teknologi']);
        $book = Book::create([
            'title' => 'Laravel Up & Running',
            'author' => 'Matt Stauffer',
            'isbn' => '978-1492041214',
            'published_year' => 2019,
        ]);
        $book->categories()->attach($cat->id);

        $copyAvailable = BookCopy::create(['book_id' => $book->id, 'inventory_code' => 'LAR-01', 'status' => 'available']);
        $copyBorrowed = BookCopy::create(['book_id' => $book->id, 'inventory_code' => 'LAR-02', 'status' => 'borrowed']);

        $this->assertEquals(1, BookCopy::available()->count());
        $this->assertEquals(1, Book::filter('Laravel', [$cat->id])->count());

        Loan::create(['user_id' => $activeMember->id, 'book_copy_id' => $copyAvailable->id, 'status' => 'pending']);
        Loan::create(['user_id' => $suspendedMember->id, 'book_copy_id' => $copyBorrowed->id, 'status' => 'borrowed']);

        $this->assertEquals(1, Loan::pending()->count());
        $this->assertEquals(1, Loan::borrowed()->count());
        $this->assertEquals(2, Loan::active()->count());
        $this->assertEquals(0, Loan::returned()->count());
    }

    public function test_blade_components_render_properly(): void
    {
        $badgeHtml = Blade::render('<x-loan-status-badge status="borrowed" />');
        $this->assertStringContainsString('Dipinjam', $badgeHtml);
        $this->assertStringContainsString('bg-blue-100', $badgeHtml);

        $pendingHtml = Blade::render('<x-loan-status-badge status="pending" />');
        $this->assertStringContainsString('Menunggu Persetujuan', $pendingHtml);

        $modalHtml = Blade::render('<x-confirm-modal title="Tes Modal" variant="rose" confirm-label="Hapus" />');
        $this->assertStringContainsString('Tes Modal', $modalHtml);
        $this->assertStringContainsString('bg-rose-600', $modalHtml);
    }

    public function test_borrowed_or_pending_book_copy_cannot_be_changed_manually(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $book = Book::create([
            'title' => 'Domain-Driven Design',
            'author' => 'Eric Evans',
            'isbn' => '978-0321125217',
            'published_year' => 2003,
        ]);

        // Copy dengan Loan borrowed tidak bisa diubah menjadi available/damaged/lost
        $borrowedCopy = BookCopy::create(['book_id' => $book->id, 'inventory_code' => 'DDD-01', 'status' => 'borrowed']);
        Loan::create(['user_id' => $member->id, 'book_copy_id' => $borrowedCopy->id, 'status' => 'borrowed']);

        $this->actingAs($admin)
            ->put(route('copies.update', $borrowedCopy), ['status' => 'available'])
            ->assertSessionHas('error');
        $this->assertEquals('borrowed', $borrowedCopy->fresh()->status);

        $this->actingAs($admin)
            ->put(route('copies.update', $borrowedCopy), ['status' => 'damaged'])
            ->assertSessionHas('error');
        $this->assertEquals('borrowed', $borrowedCopy->fresh()->status);

        // Copy dengan Loan pending tidak bisa dibuat available secara manual
        $reservedCopy = BookCopy::create(['book_id' => $book->id, 'inventory_code' => 'DDD-02', 'status' => 'reserved']);
        Loan::create(['user_id' => $member->id, 'book_copy_id' => $reservedCopy->id, 'status' => 'pending']);

        $this->actingAs($admin)
            ->put(route('copies.update', $reservedCopy), ['status' => 'available'])
            ->assertSessionHas('error');
        $this->assertEquals('reserved', $reservedCopy->fresh()->status);

        // Copy available tanpa pinjaman aktif tidak boleh diset manual ke borrowed
        $freeCopy = BookCopy::create(['book_id' => $book->id, 'inventory_code' => 'DDD-03', 'status' => 'available']);
        $this->actingAs($admin)
            ->put(route('copies.update', $freeCopy), ['status' => 'borrowed'])
            ->assertSessionHasErrors('status');
        $this->assertEquals('available', $freeCopy->fresh()->status);

        // Copy available dapat diubah ke damaged
        $this->actingAs($admin)
            ->put(route('copies.update', $freeCopy), ['status' => 'damaged'])
            ->assertSessionHas('success');
        $this->assertEquals('damaged', $freeCopy->fresh()->status);
    }

    public function test_update_book_and_category_requests_handle_unique_ignore_properly(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $book1 = Book::create(['title' => 'Buku 1', 'author' => 'A', 'isbn' => '978-100-001', 'published_year' => 2020]);
        $book2 = Book::create(['title' => 'Buku 2', 'author' => 'B', 'isbn' => '978-100-002', 'published_year' => 2021]);

        // Update dengan ISBN milik sendiri harus berhasil
        $this->actingAs($admin)->put(route('books.update', $book1), [
            'title' => 'Buku 1 Revisi',
            'author' => 'A',
            'isbn' => '978-100-001',
            'published_year' => 2020,
        ])->assertSessionHasNoErrors();

        // Update dengan ISBN milik buku lain harus gagal validasi
        $this->actingAs($admin)->put(route('books.update', $book1), [
            'title' => 'Buku 1 Revisi',
            'author' => 'A',
            'isbn' => '978-100-002',
            'published_year' => 2020,
        ])->assertSessionHasErrors('isbn');

        $cat1 = Category::create(['name' => 'Sejarah']);
        $cat2 = Category::create(['name' => 'Sains']);

        // Update dengan nama kategori milik sendiri harus berhasil
        $this->actingAs($admin)->put(route('categories.update', $cat1), [
            'name' => 'Sejarah',
        ])->assertSessionHasNoErrors();

        // Update dengan nama kategori lain harus gagal validasi
        $this->actingAs($admin)->put(route('categories.update', $cat1), [
            'name' => $cat2->name,
        ])->assertSessionHasErrors('name');
    }
}
