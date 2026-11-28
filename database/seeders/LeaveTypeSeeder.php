<?php

namespace Database\Seeders;

use App\Models\LeaveType;
use Illuminate\Database\Seeder;

class LeaveTypeSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['name' => 'إجازة سنوية', 'kind' => 'vacation', 'color' => '#0082F6', 'days_per_year' => 14, 'is_paid' => true],
            ['name' => 'إجازة مرضية', 'kind' => 'sick', 'color' => '#dc2626', 'days_per_year' => 10, 'is_paid' => true],
            ['name' => 'إجازة طارئة', 'kind' => 'other', 'color' => '#f59e0b', 'days_per_year' => 3, 'is_paid' => true],
            ['name' => 'إجازة بدون أجر', 'kind' => 'other', 'color' => '#64748b', 'days_per_year' => null, 'is_paid' => false],
            // Monthly, non-cumulative: half a day (4 hours) a month for short emergencies or a late arrival.
            ['name' => 'إذن / تأخير', 'kind' => 'other', 'color' => '#864690', 'days_per_year' => 4, 'period' => 'monthly', 'unit' => 'hour', 'counts_lateness' => true, 'is_paid' => true],
        ];
        foreach ($rows as $i => $r) {
            LeaveType::firstOrCreate(['name' => $r['name']], $r + ['sort' => $i]);
        }
    }
}
