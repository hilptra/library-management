<?php

/**
 * Script Verifikasi Concurrency MySQL InnoDB (5 Skenario Paralel).
 *
 * CARA MENJALANKAN (di Terminal Laragon normal):
 * 1. Pastikan database khusus `library_management_concurrency_test` sudah dibuat & dimigrasi:
 *    mysql -u root -e "CREATE DATABASE IF NOT EXISTS library_management_concurrency_test;"
 *    $env:DB_DATABASE="library_management_concurrency_test"; php artisan migrate --force
 * 2. Jalankan script ini:
 *    php tests/Concurrency/mysql_innodb_concurrency_verify.php
 */

require __DIR__.'/../../vendor/autoload.php';

$targetDb = 'library_management_concurrency_test';

putenv('DB_CONNECTION=mysql');
putenv('DB_HOST=127.0.0.1');
putenv('DB_PORT=3306');
putenv("DB_DATABASE={$targetDb}");
putenv('DB_USERNAME=root');
putenv('DB_PASSWORD=');
putenv('CACHE_STORE=array');

$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Loan;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

$activeDb = DB::connection()->getDatabaseName();
if ($activeDb !== $targetDb) {
    fwrite(STDERR, "ABORTED: Database aktif '{$activeDb}' bukan '{$targetDb}'.\n");
    exit(1);
}

// Cek Versi MySQL & Engine InnoDB
$mysqlVersion = DB::selectOne('SELECT VERSION() as v')->v;
$maxConn = DB::selectOne('SELECT @@max_connections as c')->c;
echo "MySQL Version: {$mysqlVersion} | max_connections: {$maxConn} | DB: {$activeDb}\n";

$engines = DB::select("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME IN ('users', 'loans', 'book_copies')", [$targetDb]);
foreach ($engines as $row) {
    echo " - Table {$row->TABLE_NAME}: {$row->ENGINE}\n";
    if (strtoupper($row->ENGINE) !== 'INNODB') {
        fwrite(STDERR, "ERROR: Tabel {$row->TABLE_NAME} bukan InnoDB!\n");
        exit(1);
    }
}

function runParallelWorkers(array $commands, int $timeoutSeconds = 15): array
{
    $barrier = sys_get_temp_dir().DIRECTORY_SEPARATOR.'agy_barrier_'.uniqid().'.lock';
    @unlink($barrier);

    $procs = [];
    foreach ($commands as $idx => $cmd) {
        $fullCmd = $cmd.' --db=library_management_concurrency_test --barrier='.escapeshellarg($barrier);
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = proc_open($fullCmd, $descriptors, $pipes, __DIR__.'/../..');
        fclose($pipes[0]);
        $procs[$idx] = ['proc' => $proc, 'pipes' => $pipes];
    }

    // Beri waktu worker boot Laravel lalu lepaskan barrier secara bersamaan
    usleep(350000);
    file_put_contents($barrier, 'GO');

    $results = [];
    $start = microtime(true);
    foreach ($procs as $idx => $item) {
        while (true) {
            $status = proc_get_status($item['proc']);
            if (! $status['running']) {
                break;
            }
            if ((microtime(true) - $start) > $timeoutSeconds) {
                proc_terminate($item['proc'], 9);
                $results[$idx] = ['status' => 'timeout', 'raw' => ''];
                break;
            }
            usleep(10000);
        }

        $stdout = stream_get_contents($item['pipes'][1]);
        $stderr = stream_get_contents($item['pipes'][2]);
        fclose($item['pipes'][1]);
        fclose($item['pipes'][2]);
        proc_close($item['proc']);

        if (! isset($results[$idx])) {
            $decoded = json_decode(trim($stdout), true);
            $results[$idx] = $decoded ?: ['status' => 'raw', 'stdout' => $stdout, 'stderr' => $stderr];
        }
    }

    @unlink($barrier);

    return $results;
}

$workerPath = escapeshellarg(__DIR__.'/worker.php');
$php = escapeshellarg(PHP_BINARY);
$createdBookIds = [];
$createdUserIds = [];

try {
    Setting::set('max_active_loans', '3');
    Setting::set('loan_duration_days', '7');

    // Scenario 1: One BookCopy, Two Members
    $m1 = User::factory()->create(['role' => 'member', 'status' => 'active']);
    $m2 = User::factory()->create(['role' => 'member', 'status' => 'active']);
    $b1 = Book::create(['title' => 'Conc S1', 'author' => 'A', 'isbn' => 'CONC-S1-'.uniqid(), 'published_year' => 2024]);
    $c1 = BookCopy::create(['book_id' => $b1->id, 'inventory_code' => 'C-S1-'.uniqid(), 'status' => 'available']);
    $createdUserIds = array_merge($createdUserIds, [$m1->id, $m2->id]);
    $createdBookIds[] = $b1->id;

    $res1 = runParallelWorkers([
        "{$php} {$workerPath} --action=request_loan --user-id={$m1->id} --book-id={$b1->id}",
        "{$php} {$workerPath} --action=request_loan --user-id={$m2->id} --book-id={$b1->id}",
    ]);
    $ok1 = count(array_filter($res1, fn ($r) => ($r['status'] ?? '') === 'ok'));
    $loansCount1 = Loan::where('book_copy_id', $c1->id)->whereIn('status', ['pending', 'borrowed'])->count();
    echo "[Scenario 1] OK={$ok1}/2 | ActiveLoansOnCopy={$loansCount1} | CopyStatus={$c1->fresh()->status}\n";

    // Scenario 2: Same Member, Same Book (2 copies available)
    $m3 = User::factory()->create(['role' => 'member', 'status' => 'active']);
    $b2 = Book::create(['title' => 'Conc S2', 'author' => 'A', 'isbn' => 'CONC-S2-'.uniqid(), 'published_year' => 2024]);
    BookCopy::create(['book_id' => $b2->id, 'inventory_code' => 'C-S2A-'.uniqid(), 'status' => 'available']);
    BookCopy::create(['book_id' => $b2->id, 'inventory_code' => 'C-S2B-'.uniqid(), 'status' => 'available']);
    $createdUserIds[] = $m3->id;
    $createdBookIds[] = $b2->id;

    $res2 = runParallelWorkers([
        "{$php} {$workerPath} --action=request_loan --user-id={$m3->id} --book-id={$b2->id}",
        "{$php} {$workerPath} --action=request_loan --user-id={$m3->id} --book-id={$b2->id}",
    ]);
    $ok2 = count(array_filter($res2, fn ($r) => ($r['status'] ?? '') === 'ok'));
    $loansCount2 = Loan::where('user_id', $m3->id)->whereIn('status', ['pending', 'borrowed'])->count();
    echo "[Scenario 2] OK={$ok2}/2 | MemberLoansForBook={$loansCount2}\n";

    // Scenario 3: Member Loan Quota (max 3, already 2 active, 2 parallel requests for 2 different books)
    $m4 = User::factory()->create(['role' => 'member', 'status' => 'active']);
    $createdUserIds[] = $m4->id;
    for ($i = 1; $i <= 2; $i++) {
        $bx = Book::create(['title' => "Seed {$i}", 'author' => 'A', 'isbn' => "CONC-S3-{$i}-".uniqid(), 'published_year' => 2024]);
        $cx = BookCopy::create(['book_id' => $bx->id, 'inventory_code' => "C-S3-{$i}-".uniqid(), 'status' => 'borrowed']);
        Loan::create(['user_id' => $m4->id, 'book_copy_id' => $cx->id, 'status' => 'borrowed']);
        $createdBookIds[] = $bx->id;
    }
    $b3a = Book::create(['title' => 'Conc S3A', 'author' => 'A', 'isbn' => 'CONC-S3A-'.uniqid(), 'published_year' => 2024]);
    $b3b = Book::create(['title' => 'Conc S3B', 'author' => 'A', 'isbn' => 'CONC-S3B-'.uniqid(), 'published_year' => 2024]);
    BookCopy::create(['book_id' => $b3a->id, 'inventory_code' => 'C-S3A-'.uniqid(), 'status' => 'available']);
    BookCopy::create(['book_id' => $b3b->id, 'inventory_code' => 'C-S3B-'.uniqid(), 'status' => 'available']);
    $createdBookIds = array_merge($createdBookIds, [$b3a->id, $b3b->id]);

    $res3 = runParallelWorkers([
        "{$php} {$workerPath} --action=request_loan --user-id={$m4->id} --book-id={$b3a->id}",
        "{$php} {$workerPath} --action=request_loan --user-id={$m4->id} --book-id={$b3b->id}",
    ]);
    $ok3 = count(array_filter($res3, fn ($r) => ($r['status'] ?? '') === 'ok'));
    $totalActive3 = Loan::where('user_id', $m4->id)->whereIn('status', ['pending', 'borrowed'])->count();
    echo "[Scenario 3] OK={$ok3}/2 | TotalActiveLoans={$totalActive3} (max=3)\n";

    // Scenario 4: Approve vs Cancel
    $m5 = User::factory()->create(['role' => 'member', 'status' => 'active']);
    $b4 = Book::create(['title' => 'Conc S4', 'author' => 'A', 'isbn' => 'CONC-S4-'.uniqid(), 'published_year' => 2024]);
    $c4 = BookCopy::create(['book_id' => $b4->id, 'inventory_code' => 'C-S4-'.uniqid(), 'status' => 'reserved']);
    $l4 = Loan::create(['user_id' => $m5->id, 'book_copy_id' => $c4->id, 'status' => 'pending']);
    $createdUserIds[] = $m5->id;
    $createdBookIds[] = $b4->id;

    $res4 = runParallelWorkers([
        "{$php} {$workerPath} --action=approve_loan --loan-id={$l4->id}",
        "{$php} {$workerPath} --action=cancel_loan --loan-id={$l4->id}",
    ]);
    $ok4 = count(array_filter($res4, fn ($r) => ($r['status'] ?? '') === 'ok'));
    echo "[Scenario 4] OK={$ok4}/2 | LoanStatus={$l4->fresh()->status} | CopyStatus={$c4->fresh()->status}\n";

    // Scenario 5: Double Return
    $m6 = User::factory()->create(['role' => 'member', 'status' => 'active']);
    $b5 = Book::create(['title' => 'Conc S5', 'author' => 'A', 'isbn' => 'CONC-S5-'.uniqid(), 'published_year' => 2024]);
    $c5 = BookCopy::create(['book_id' => $b5->id, 'inventory_code' => 'C-S5-'.uniqid(), 'status' => 'borrowed']);
    $l5 = Loan::create(['user_id' => $m6->id, 'book_copy_id' => $c5->id, 'status' => 'borrowed', 'loan_date' => now()->subDays(5), 'due_date' => now()->addDays(2)]);
    $createdUserIds[] = $m6->id;
    $createdBookIds[] = $b5->id;

    $res5 = runParallelWorkers([
        "{$php} {$workerPath} --action=return_loan --loan-id={$l5->id}",
        "{$php} {$workerPath} --action=return_loan --loan-id={$l5->id}",
    ]);
    $ok5 = count(array_filter($res5, fn ($r) => ($r['status'] ?? '') === 'ok'));
    echo "[Scenario 5] OK={$ok5}/2 | LoanStatus={$l5->fresh()->status} | CopyStatus={$c5->fresh()->status}\n";
} finally {
    // Cleanup data testing terisolasi
    if (! empty($createdUserIds)) {
        Loan::whereIn('user_id', $createdUserIds)->delete();
        DB::table('notifications')->whereIn('notifiable_id', $createdUserIds)->delete();
        User::whereIn('id', $createdUserIds)->delete();
    }
    if (! empty($createdBookIds)) {
        Book::whereIn('id', $createdBookIds)->delete();
    }
}
