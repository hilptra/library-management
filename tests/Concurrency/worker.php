<?php

/**
 * Worker CLI independen untuk menguji concurrency nyata pada MySQL InnoDB.
 * Dipanggil secara paralel oleh mysql_innodb_concurrency_verify.php via proc_open().
 */

require __DIR__.'/../../vendor/autoload.php';

$options = getopt('', ['db:', 'action:', 'user-id::', 'book-id::', 'loan-id::', 'barrier:']);

$dbName = $options['db'] ?? '';
if ($dbName !== 'library_management_concurrency_test') {
    fwrite(STDERR, "ABORTED: Database target harus 'library_management_concurrency_test'.\n");
    exit(2);
}

// Override env sebelum boot Laravel agar tidak menyentuh DB dev/prod
putenv("DB_CONNECTION=mysql");
putenv("DB_HOST=127.0.0.1");
putenv("DB_PORT=3306");
putenv("DB_DATABASE={$dbName}");
putenv("DB_USERNAME=root");
putenv("DB_PASSWORD=");
putenv("CACHE_STORE=array");

$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

// Pastikan koneksi aktif benar-benar mengarah ke database testing khusus
$activeDb = Illuminate\Support\Facades\DB::connection()->getDatabaseName();
if ($activeDb !== 'library_management_concurrency_test') {
    fwrite(STDERR, "ABORTED: Active DB adalah '{$activeDb}', bukan 'library_management_concurrency_test'.\n");
    exit(2);
}

// Sinkronisasi barrier berbasis file agar semua worker mulai bersamaan
$barrierFile = $options['barrier'];
$deadline = microtime(true) + 10.0;
while (! file_exists($barrierFile)) {
    if (microtime(true) > $deadline) {
        fwrite(STDERR, "TIMEOUT menunggu barrier file.\n");
        exit(3);
    }
    usleep(5000);
}

$action = $options['action'] ?? '';
$loanService = $app->make(App\Services\LoanService::class);
$returnService = $app->make(App\Services\ReturnService::class);

try {
    switch ($action) {
        case 'request_loan':
            $user = App\Models\User::findOrFail((int) $options['user-id']);
            $book = App\Models\Book::findOrFail((int) $options['book-id']);
            $loan = $loanService->requestLoan($user, $book);
            echo json_encode(['status' => 'ok', 'loan_id' => $loan->id]);
            break;

        case 'approve_loan':
            $loan = App\Models\Loan::findOrFail((int) $options['loan-id']);
            $loanService->approveLoan($loan);
            echo json_encode(['status' => 'ok', 'action' => 'approved']);
            break;

        case 'cancel_loan':
            $loan = App\Models\Loan::findOrFail((int) $options['loan-id']);
            $loanService->cancelLoan($loan);
            echo json_encode(['status' => 'ok', 'action' => 'cancelled']);
            break;

        case 'return_loan':
            $loan = App\Models\Loan::findOrFail((int) $options['loan-id']);
            $returnService->processReturn($loan);
            echo json_encode(['status' => 'ok', 'action' => 'returned']);
            break;

        default:
            fwrite(STDERR, "Action tidak dikenal: {$action}\n");
            exit(4);
    }
} catch (DomainException $e) {
    echo json_encode(['status' => 'rejected', 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    exit(1);
}
