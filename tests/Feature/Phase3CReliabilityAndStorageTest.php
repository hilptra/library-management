<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Loan;
use App\Models\User;
use App\Services\LoanService;
use App\Services\ReturnService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class Phase3CReliabilityAndStorageTest extends TestCase
{
    use RefreshDatabase;

    public function test_return_rollback_when_copy_update_fails(): void
    {
        Notification::fake();

        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $book = Book::create([
            'title' => 'Test Return Rollback',
            'author' => 'Penulis',
            'isbn' => '978-600-001',
            'published_year' => 2022,
        ]);
        $copy = BookCopy::create(['book_id' => $book->id, 'inventory_code' => 'RET-01', 'status' => 'borrowed']);
        $loan = Loan::create([
            'user_id' => $member->id,
            'book_copy_id' => $copy->id,
            'status' => 'borrowed',
            'loan_date' => now()->subDays(2),
            'due_date' => now()->addDays(5),
        ]);

        BookCopy::updating(function () {
            throw new DomainException('Simulasi gagal update copy saat return');
        });

        try {
            app(ReturnService::class)->processReturn($loan);
            $this->fail('Seharusnya melempar DomainException');
        } catch (DomainException $e) {
            $this->assertSame('Simulasi gagal update copy saat return', $e->getMessage());
        } finally {
            BookCopy::flushEventListeners();
        }

        $this->assertEquals('borrowed', $loan->fresh()->status);
        $this->assertEquals('borrowed', $copy->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_notification_failure_after_commit_does_not_rollback_transaction(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $book = Book::create([
            'title' => 'Test Notif Failure',
            'author' => 'Penulis',
            'isbn' => '978-600-002',
            'published_year' => 2022,
        ]);
        $copy = BookCopy::create(['book_id' => $book->id, 'inventory_code' => 'NOTIF-01', 'status' => 'reserved']);
        $loan = Loan::create([
            'user_id' => $member->id,
            'book_copy_id' => $copy->id,
            'status' => 'pending',
        ]);

        Notification::shouldReceive('send')->andThrow(new RuntimeException('Simulasi notifikasi gagal'));

        $this->actingAs($admin)
            ->patch(route('admin.loans.approve', $loan))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertEquals('borrowed', $loan->fresh()->status);
        $this->assertEquals('borrowed', $copy->fresh()->status);
    }

    public function test_cover_upload_accepts_valid_image_and_rejects_invalid_file(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        // Tolak file bukan gambar (misal script PHP / text)
        $this->actingAs($admin)->post(route('books.store'), [
            'title' => 'Buku Invalid Cover',
            'author' => 'Penulis',
            'isbn' => '978-600-003',
            'published_year' => 2022,
            'cover_image' => UploadedFile::fake()->create('exploit.php', 10, 'application/x-php'),
        ])->assertSessionHasErrors('cover_image');

        // Terima gambar valid JPG
        $validImage = UploadedFile::fake()->image('cover.jpg', 300, 400);
        $this->actingAs($admin)->post(route('books.store'), [
            'title' => 'Buku Valid Cover',
            'author' => 'Penulis',
            'isbn' => '978-600-004',
            'published_year' => 2022,
            'cover_image' => $validImage,
        ])->assertSessionHasNoErrors();

        $book = Book::where('isbn', '978-600-004')->firstOrFail();
        $this->assertNotNull($book->cover_image);
        Storage::disk('public')->assertExists($book->cover_image);
    }

    public function test_cover_replacement_preserves_old_cover_and_deletes_new_cover_when_db_fails(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $oldCover = UploadedFile::fake()->image('old.jpg')->store('covers', 'public');
        $book = Book::create([
            'title' => 'Buku Ganti Cover',
            'author' => 'Penulis',
            'isbn' => '978-600-005',
            'published_year' => 2022,
            'cover_image' => $oldCover,
        ]);

        Book::updating(function () {
            throw new RuntimeException('Simulasi gagal DB saat update buku');
        });

        try {
            $this->actingAs($admin)->put(route('books.update', $book), [
                'title' => 'Buku Ganti Cover Baru',
                'author' => 'Penulis',
                'isbn' => '978-600-005',
                'published_year' => 2022,
                'cover_image' => UploadedFile::fake()->image('new.jpg'),
            ]);
        } finally {
            Book::flushEventListeners();
        }

        // Cover lama harus tetap ada dan tidak terhapus
        Storage::disk('public')->assertExists($oldCover);
        // Hanya ada 1 file di folder covers (file baru yang gagal sudah dibersihkan)
        $this->assertCount(1, Storage::disk('public')->files('covers'));
        $this->assertEquals($oldCover, $book->fresh()->cover_image);
    }

    public function test_store_and_update_abort_safely_when_storage_put_returns_false(): void
    {
        Log::spy();
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $mockDisk = Mockery::mock();
        $mockDisk->shouldReceive('putFileAs')->twice()->andReturn(false);
        Storage::shouldReceive('disk')->with('public')->andReturn($mockDisk);

        // 1. Saat store() gagal menulis file (return false), record buku tidak dibuat
        $this->actingAs($admin)->post(route('books.store'), [
            'title' => 'Buku Gagal Upload',
            'author' => 'Penulis',
            'isbn' => '978-600-010',
            'published_year' => 2023,
            'cover_image' => UploadedFile::fake()->image('cover.jpg'),
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertDatabaseMissing('books', ['isbn' => '978-600-010']);

        // 2. Saat update() gagal menulis file (return false), cover lama tetap dipertahankan
        $book = Book::create([
            'title' => 'Buku Existing',
            'author' => 'Penulis',
            'isbn' => '978-600-011',
            'published_year' => 2023,
            'cover_image' => 'covers/existing.jpg',
        ]);

        $this->actingAs($admin)->put(route('books.update', $book), [
            'title' => 'Buku Existing Diubah',
            'author' => 'Penulis',
            'isbn' => '978-600-011',
            'published_year' => 2023,
            'cover_image' => UploadedFile::fake()->image('new-cover.jpg'),
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertEquals('covers/existing.jpg', $book->fresh()->cover_image);
        $this->assertEquals('Buku Existing', $book->fresh()->title);
        Log::shouldHaveReceived('error')->twice();
    }

    public function test_book_without_loans_can_be_deleted_and_removes_cover(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $coverPath = UploadedFile::fake()->image('hapus.jpg')->store('covers', 'public');
        $book = Book::create([
            'title' => 'Buku Siap Hapus',
            'author' => 'Penulis',
            'isbn' => '978-600-012',
            'published_year' => 2022,
            'cover_image' => $coverPath,
        ]);
        BookCopy::create(['book_id' => $book->id, 'inventory_code' => 'DEL-01', 'status' => 'available']);

        $this->actingAs($admin)
            ->delete(route('books.destroy', $book))
            ->assertRedirect(route('books.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('books', ['id' => $book->id]);
        Storage::disk('public')->assertMissing($coverPath);
    }

    public function test_destroy_and_update_succeed_and_log_warning_when_storage_delete_returns_false(): void
    {
        Log::spy();
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $mockDisk = Mockery::mock();
        $mockDisk->shouldReceive('putFileAs')->once()->andReturn('covers/new.jpg');
        $mockDisk->shouldReceive('delete')->twice()->andReturn(false);
        Storage::shouldReceive('disk')->with('public')->andReturn($mockDisk);

        $book = Book::create([
            'title' => 'Buku Delete False',
            'author' => 'Penulis',
            'isbn' => '978-600-013',
            'published_year' => 2022,
            'cover_image' => 'covers/old.jpg',
        ]);

        // Update berhasil walau delete cover lama mengembalikan false
        $this->actingAs($admin)->put(route('books.update', $book), [
            'title' => 'Buku Delete False Updated',
            'author' => 'Penulis',
            'isbn' => '978-600-013',
            'published_year' => 2022,
            'cover_image' => UploadedFile::fake()->image('new.jpg'),
        ])->assertRedirect(route('books.index'))->assertSessionHas('success');

        $this->assertEquals('covers/new.jpg', $book->fresh()->cover_image);

        // Destroy berhasil walau delete cover mengembalikan false
        $this->actingAs($admin)
            ->delete(route('books.destroy', $book))
            ->assertRedirect(route('books.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('books', ['id' => $book->id]);
        Log::shouldHaveReceived('warning')->twice();
    }
}
