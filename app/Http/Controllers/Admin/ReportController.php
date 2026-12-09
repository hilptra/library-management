<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Loan;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    private function getDateRange(Request $request): array
    {
        $rules = [
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ];

        if ($request->filled('date_from')) {
            $rules['date_to'][] = 'after_or_equal:date_from';
        }

        $validated = $request->validate($rules);

        $dateFrom = ! empty($validated['date_from'])
            ? Carbon::parse($validated['date_from'])->startOfDay()
            : now()->startOfMonth();

        $dateTo = ! empty($validated['date_to'])
            ? Carbon::parse($validated['date_to'])->endOfDay()
            : now()->endOfDay();

        return [$dateFrom, $dateTo];
    }

    public function index(Request $request)
    {
        [$dateFrom, $dateTo] = $this->getDateRange($request);

        $stats = Loan::whereBetween('created_at', [$dateFrom, $dateTo])
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = 'borrowed' THEN 1 ELSE 0 END) as borrowed")
            ->selectRaw("SUM(CASE WHEN status = 'returned' THEN 1 ELSE 0 END) as returned")
            ->selectRaw("SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected")
            ->selectRaw("SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled")
            ->selectRaw('COALESCE(SUM(fine_amount), 0) as total_fine')
            ->first();

        $summary = [
            'total' => (int) ($stats->total ?? 0),
            'borrowed' => (int) ($stats->borrowed ?? 0),
            'returned' => (int) ($stats->returned ?? 0),
            'rejected' => (int) ($stats->rejected ?? 0),
            'cancelled' => (int) ($stats->cancelled ?? 0),
            'totalFine' => (float) ($stats->total_fine ?? 0),
        ];

        $topBookStats = Loan::query()
            ->join('book_copies', 'loans.book_copy_id', '=', 'book_copies.id')
            ->whereBetween('loans.created_at', [$dateFrom, $dateTo])
            ->selectRaw('book_copies.book_id, COUNT(*) as total')
            ->groupBy('book_copies.book_id')
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        $booksById = Book::whereIn('id', $topBookStats->pluck('book_id'))
            ->get()
            ->keyBy('id');

        $topBooks = $topBookStats->map(fn ($row) => [
            'book' => $booksById->get($row->book_id),
            'total' => (int) $row->total,
        ])->filter(fn ($item) => $item['book'] !== null)->values();

        return view('admin.report.index', [
            'summary' => $summary,
            'topBooks' => $topBooks,
            'dateFrom' => $dateFrom->format('Y-m-d'),
            'dateTo' => $dateTo->format('Y-m-d'),
        ]);
    }

    private function sanitizeCsvCell(mixed $value): string
    {
        $string = (string) ($value ?? '');

        if ($string === '') {
            return '';
        }

        if (preg_match('/^(?:[\x00-\x20]*[=+\-@]|[\t\r\n])/u', $string) === 1) {
            return "'".$string;
        }

        return $string;
    }

    public function export(Request $request)
    {
        [$dateFrom, $dateTo] = $this->getDateRange($request);

        $filename = 'laporan-peminjaman-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($dateFrom, $dateTo) {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, ['Nama Anggota', 'Judul Buku', 'Kode Eksemplar', 'Tgl Pinjam', 'Jatuh Tempo', 'Tgl Kembali', 'Denda', 'Status']);

            $rows = Loan::query()
                ->leftJoin('users', 'loans.user_id', '=', 'users.id')
                ->leftJoin('book_copies', 'loans.book_copy_id', '=', 'book_copies.id')
                ->leftJoin('books', 'book_copies.book_id', '=', 'books.id')
                ->whereBetween('loans.created_at', [$dateFrom, $dateTo])
                ->select([
                    'loans.id',
                    'loans.loan_date',
                    'loans.due_date',
                    'loans.return_date',
                    'loans.fine_amount',
                    'loans.status',
                    'users.name as user_name',
                    'books.title as book_title',
                    'book_copies.inventory_code as inventory_code',
                ])
                ->orderByDesc('loans.created_at')
                ->orderByDesc('loans.id')
                ->cursor();

            foreach ($rows as $loan) {
                fputcsv($handle, [
                    $loan->user_name !== null && $loan->user_name !== '' ? $this->sanitizeCsvCell($loan->user_name) : '-',
                    $loan->book_title !== null && $loan->book_title !== '' ? $this->sanitizeCsvCell($loan->book_title) : '-',
                    $loan->inventory_code !== null && $loan->inventory_code !== '' ? $this->sanitizeCsvCell($loan->inventory_code) : '-',
                    $loan->loan_date?->format('Y-m-d') ?? '-',
                    $loan->due_date?->format('Y-m-d') ?? '-',
                    $loan->return_date?->format('Y-m-d') ?? '-',
                    $loan->fine_amount,
                    $loan->status !== null && $loan->status !== '' ? $this->sanitizeCsvCell($loan->status) : '-',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
