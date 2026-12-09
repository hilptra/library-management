<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Category;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Phase1SecurityAndBugFixTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages_accessible_by_guest_member_and_admin(): void
    {
        $this->get('/')->assertStatus(200);
        $this->get('/catalog')->assertStatus(200);

        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $this->actingAs($member)->get('/')->assertStatus(200)->assertSee('Dashboard Member');

        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->actingAs($admin)->get('/')->assertStatus(200)->assertSee('Dashboard Admin');
    }

    public function test_admin_book_search_respects_category_filter(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $fiksi = Category::create(['name' => 'Fiksi']);
        $sains = Category::create(['name' => 'Sains']);

        $bookFiksi = Book::create([
            'title' => 'Laskar Pelangi',
            'author' => 'Andrea Hirata',
            'isbn' => '978-000-001',
            'published_year' => 2005,
        ]);
        $bookFiksi->categories()->attach($fiksi->id);

        $bookSains = Book::create([
            'title' => 'Pelangi di Langit',
            'author' => 'Dr. Sains',
            'isbn' => '978-000-002',
            'published_year' => 2020,
        ]);
        $bookSains->categories()->attach($sains->id);

        // Search saja
        $this->actingAs($admin)
            ->get(route('books.index', ['search' => 'Pelangi']))
            ->assertStatus(200)
            ->assertSee('Laskar Pelangi')
            ->assertSee('Pelangi di Langit');

        // Filter kategori saja
        $this->actingAs($admin)
            ->get(route('books.index', ['categories' => [$fiksi->id]]))
            ->assertStatus(200)
            ->assertSee('Laskar Pelangi')
            ->assertDontSee('Pelangi di Langit');

        // Search + filter kategori (sebelumnya bocor karena orWhere)
        $this->actingAs($admin)
            ->get(route('books.index', ['search' => 'Pelangi', 'categories' => [$fiksi->id]]))
            ->assertStatus(200)
            ->assertSee('Laskar Pelangi')
            ->assertDontSee('Pelangi di Langit');

        // Search tanpa hasil
        $this->actingAs($admin)
            ->get(route('books.index', ['search' => 'JudulYangTidakAda123']))
            ->assertStatus(200)
            ->assertDontSee('Laskar Pelangi')
            ->assertDontSee('Pelangi di Langit');
    }

    public function test_admin_cannot_suspend_self_or_manage_other_admin(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $otherAdmin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);

        // Tidak bisa akses / suspend diri sendiri
        $this->actingAs($admin)->get(route('admin.users.show', $admin))->assertStatus(403);
        $this->actingAs($admin)->patch(route('admin.users.update', $admin), ['name' => 'Hacked'])->assertStatus(403);
        $this->actingAs($admin)->patch(route('admin.users.toggle-status', $admin))->assertStatus(403);

        // Tidak bisa akses / ubah / suspend admin lain
        $this->actingAs($admin)->get(route('admin.users.show', $otherAdmin))->assertStatus(403);
        $this->actingAs($admin)->patch(route('admin.users.update', $otherAdmin), ['name' => 'Hacked'])->assertStatus(403);
        $this->actingAs($admin)->patch(route('admin.users.toggle-status', $otherAdmin))->assertStatus(403);

        // Bisa mengelola member yang sah
        $this->actingAs($admin)->patch(route('admin.users.toggle-status', $member))->assertRedirect();
        $this->assertEquals('suspended', $member->fresh()->status);
    }

    public function test_user_role_and_status_are_not_mass_assignable(): void
    {
        $user = new User([
            'name' => 'Test User',
            'email' => 'mass@example.com',
            'password' => 'password123',
            'role' => 'admin',
            'status' => 'suspended',
        ]);

        $this->assertNull($user->role);
        $this->assertNull($user->status);
    }

    public function test_report_validates_date_range(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $this->actingAs($admin)
            ->get(route('admin.reports.index', ['date_from' => 'bukan-tanggal']))
            ->assertSessionHasErrors('date_from');

        $this->actingAs($admin)
            ->get(route('admin.reports.index', ['date_from' => '2026-09-20', 'date_to' => '2026-09-10']))
            ->assertSessionHasErrors('date_to');
    }

    public function test_admin_loans_validates_status_parameter(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $this->actingAs($admin)
            ->get(route('admin.loans.index', ['status' => 'invalid_status']))
            ->assertSessionHasErrors('status');

        $this->actingAs($admin)
            ->get(route('admin.loans.index', ['status' => 'pending']))
            ->assertStatus(200);
    }

    public function test_book_and_copy_with_loans_cannot_be_deleted_and_cover_is_preserved(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);

        $coverPath = UploadedFile::fake()->image('cover.jpg')->store('covers', 'public');

        $book = Book::create([
            'title' => 'Buku Dengan Peminjaman',
            'author' => 'Penulis',
            'isbn' => '978-999-001',
            'published_year' => 2022,
            'cover_image' => $coverPath,
        ]);

        $copy = BookCopy::create([
            'book_id' => $book->id,
            'inventory_code' => 'BOOK-1-01',
            'status' => 'borrowed',
        ]);

        Loan::create([
            'user_id' => $member->id,
            'book_copy_id' => $copy->id,
            'status' => 'borrowed',
            'loan_date' => now(),
            'due_date' => now()->addDays(7),
        ]);

        // Hapus copy ditolak
        $this->actingAs($admin)
            ->delete(route('copies.destroy', $copy))
            ->assertRedirect(route('books.show', $book))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('book_copies', ['id' => $copy->id]);

        // Hapus buku ditolak dan cover tetap ada
        $this->actingAs($admin)
            ->delete(route('books.destroy', $book))
            ->assertRedirect(route('books.index'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('books', ['id' => $book->id]);
        Storage::disk('public')->assertExists($coverPath);
    }
}
