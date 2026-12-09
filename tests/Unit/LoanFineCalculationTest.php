<?php

namespace Tests\Unit;

use App\Models\Loan;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoanFineCalculationTest extends TestCase
{
    use RefreshDatabase;

    public function test_fine_is_zero_when_returned_on_or_before_due_date(): void
    {
        Setting::set('fine_per_day', 2000);

        $loan = new Loan([
            'due_date' => now()->addDays(2)->toDateString(),
            'return_date' => now()->toDateString(),
        ]);

        $this->assertSame(0, $loan->calculateFine());
    }

    public function test_fine_is_calculated_accurately_when_overdue(): void
    {
        Setting::set('fine_per_day', 1500);

        $loan = new Loan([
            'due_date' => now()->subDays(4)->toDateString(),
            'return_date' => now()->toDateString(),
        ]);

        $this->assertSame(6000, $loan->calculateFine());
    }
}
