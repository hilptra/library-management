<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Loan;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class Phase2PerformanceAndOptimizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_are_cached_and_invalidated_on_update(): void
    {
        Setting::set('fine_per_day', 1500);
        $this->assertEquals('1500', Setting::get('fine_per_day'));
        $this->assertTrue(Cache::has('settings.fine_per_day'));

        Setting::set('fine_per_day', 3000);
        $this->assertFalse(Cache::has('settings.fine_per_day'));
        $this->assertEquals('3000', Setting::get('fine_per_day'));

        $this->assertEquals('default_val', Setting::get('non_existent_key', 'default_val'));
    }

    public function test_report_sql_aggregation_returns_accurate_summary_and_top_books(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);

        $book1 = Book::create([
            'title' => 'Buku Populer',
            'author' => 'Penulis A',
            'isbn' => '978-111-001',
            'published_year' => 2020,
        ]);
        $copy1 = BookCopy::create(['book_id' => $book1->id, 'inventory_code' => 'B1-01', 'status' => 'available']);

        $book2 = Book::create([
            'title' => 'Buku Biasa',
            'author' => 'Penulis B',
            'isbn' => '978-111-002',
            'published_year' => 2021,
        ]);
        $copy2 = BookCopy::create(['book_id' => $book2->id, 'inventory_code' => 'B2-01', 'status' => 'available']);

        Loan::create(['user_id' => $member->id, 'book_copy_id' => $copy1->id, 'status' => 'returned', 'fine_amount' => 5000]);
        Loan::create(['user_id' => $member->id, 'book_copy_id' => $copy1->id, 'status' => 'borrowed', 'fine_amount' => 0]);
        Loan::create(['user_id' => $member->id, 'book_copy_id' => $copy2->id, 'status' => 'cancelled', 'fine_amount' => 0]);

        $response = $this->actingAs($admin)->get(route('admin.reports.index'));
        $response->assertStatus(200);
        $response->assertViewHas('summary', function (array $summary) {
            return $summary['total'] === 3
                && $summary['borrowed'] === 1
                && $summary['returned'] === 1
                && $summary['cancelled'] === 1
                && (float) $summary['totalFine'] === 5000.0;
        });
        $response->assertViewHas('topBooks', function ($topBooks) use ($book1) {
            return $topBooks->first()['book']->id === $book1->id
                && $topBooks->first()['total'] === 2;
        });
    }

    public function test_report_csv_export_streams_and_sanitizes_formula_injection(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $member = User::factory()->create([
            'name' => '=CMD|calc',
            'role' => 'member',
            'status' => 'active',
        ]);

        $book = Book::create([
            'title' => '+SUM(A1:A2)',
            'author' => 'Penulis',
            'isbn' => '978-222-001',
            'published_year' => 2023,
        ]);
        $copy = BookCopy::create(['book_id' => $book->id, 'inventory_code' => 'B3-01', 'status' => 'borrowed']);

        Loan::create([
            'user_id' => $member->id,
            'book_copy_id' => $copy->id,
            'status' => 'borrowed',
            'loan_date' => now(),
            'due_date' => now()->addDays(7),
        ]);

        $response = $this->actingAs($admin)->get(route('admin.reports.export'));
        $response->assertStatus(200);

        $csv = $response->streamedContent();
        $this->assertStringContainsString("'=CMD|calc", $csv);
        $this->assertStringContainsString("'+SUM(A1:A2)", $csv);
    }

    public function test_member_profile_displays_loan_statistics_from_controller(): void
    {
        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $book = Book::create([
            'title' => 'Buku Profil',
            'author' => 'Penulis',
            'isbn' => '978-333-001',
            'published_year' => 2021,
        ]);
        $copy = BookCopy::create(['book_id' => $book->id, 'inventory_code' => 'B4-01', 'status' => 'available']);

        Loan::create(['user_id' => $member->id, 'book_copy_id' => $copy->id, 'status' => 'borrowed']);
        Loan::create(['user_id' => $member->id, 'book_copy_id' => $copy->id, 'status' => 'returned']);
        Loan::create(['user_id' => $member->id, 'book_copy_id' => $copy->id, 'status' => 'cancelled']);

        $response = $this->actingAs($member)->get(route('member.profile.index'));
        $response->assertStatus(200);
        $response->assertViewHas('totalLoans', 3);
        $response->assertViewHas('activeLoans', 1);
        $response->assertViewHas('returnedLoans', 1);
        $response->assertViewHas('cancelledLoans', 1);
    }

    public function test_wishlist_toggle_and_catalog_wishlist_ids(): void
    {
        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $book = Book::create([
            'title' => 'Buku Wishlist',
            'author' => 'Penulis',
            'isbn' => '978-444-001',
            'published_year' => 2022,
        ]);

        $this->actingAs($member)->post(route('member.wishlist.toggle', $book))->assertRedirect();

        $this->actingAs($member)
            ->get(route('member.books.index'))
            ->assertStatus(200)
            ->assertViewHas('wishlistedBookIds', fn ($ids) => in_array($book->id, $ids, true));
    }

    public function test_csv_export_sanitizes_all_formula_vectors_preserves_fallback_and_latest_order(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $vectors = [
            '=1+1',
            '+1+1',
            '-1+1',
            '@SUM(A1:A2)',
            ' =1+1',
            "\n=1+1",
            "\t=1+1",
        ];

        $bookSafe = Book::create([
            'title' => 'Buku Normal',
            'author' => 'Penulis',
            'isbn' => '978-555-001',
            'published_year' => 2022,
        ]);
        $copySafe = BookCopy::create(['book_id' => $bookSafe->id, 'inventory_code' => 'SAFE-01', 'status' => 'available']);

        $olderMember = User::factory()->create(['name' => 'Anggota Lama', 'role' => 'member', 'status' => 'active']);
        $olderLoan = Loan::create([
            'user_id' => $olderMember->id,
            'book_copy_id' => $copySafe->id,
            'status' => 'pending',
        ]);
        $olderLoan->timestamps = false;
        $olderLoan->update(['created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2)]);

        foreach ($vectors as $index => $vector) {
            $member = User::factory()->create(['name' => $vector, 'role' => 'member', 'status' => 'active']);
            $book = Book::create([
                'title' => $vector,
                'author' => 'Penulis',
                'isbn' => '978-555-10'.$index,
                'published_year' => 2022,
            ]);
            $copy = BookCopy::create(['book_id' => $book->id, 'inventory_code' => 'VEC-0'.$index, 'status' => 'borrowed']);

            Loan::create([
                'user_id' => $member->id,
                'book_copy_id' => $copy->id,
                'status' => 'borrowed',
                'loan_date' => now(),
                'due_date' => now()->addDays(7),
            ]);
        }

        $newestMember = User::factory()->create(['name' => 'Anggota Terbaru', 'role' => 'member', 'status' => 'active']);
        Loan::create([
            'user_id' => $newestMember->id,
            'book_copy_id' => $copySafe->id,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.reports.export'));
        $response->assertStatus(200);

        $csv = $response->streamedContent();
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $csv);
        rewind($stream);

        $rows = [];
        while (($data = fgetcsv($stream)) !== false) {
            $rows[] = $data;
        }
        fclose($stream);

        // Baris 0 adalah header, baris 1 adalah data terbaru, baris terakhir adalah data terlama
        $this->assertEquals('Anggota Terbaru', $rows[1][0]);
        $this->assertEquals('Buku Normal', $rows[1][1]);
        $this->assertEquals('-', $rows[1][3]); // fallback '-' tidak berubah menjadi "'-"
        $this->assertEquals('Anggota Lama', $rows[count($rows) - 1][0]);

        $exportedNames = array_column($rows, 0);
        foreach ($vectors as $vector) {
            $this->assertContains("'".$vector, $exportedNames);
        }
    }

    public function test_setting_seeder_invalidates_cache_and_is_idempotent(): void
    {
        Setting::set('fine_per_day', '9999');
        $this->assertEquals('9999', Setting::get('fine_per_day'));

        (new SettingSeeder)->run();
        $this->assertFalse(Cache::has('settings.fine_per_day'));
        $this->assertEquals('1000', Setting::get('fine_per_day'));
        $this->assertEquals('7', Setting::get('loan_duration_days'));
        $this->assertEquals('3', Setting::get('max_active_loans'));

        // Aman dijalankan berulang kali
        (new SettingSeeder)->run();
        $this->assertEquals('1000', Setting::get('fine_per_day'));
        $this->assertDatabaseCount('settings', 3);
    }
}
