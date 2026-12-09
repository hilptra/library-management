<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    public function run(): void
    {
        Setting::set('fine_per_day', '1000');
        Setting::set('loan_duration_days', '7');
        Setting::set('max_active_loans', '3');
    }
}
