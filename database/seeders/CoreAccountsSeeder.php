<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CoreAccountsSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['1100', 'Cash and bank', 'asset'],
            ['1200', 'Trade receivables', 'asset'],
            ['1300', 'Inventory', 'asset'],
            ['2100', 'Trade payables', 'liability'],
            ['2200', 'Payroll payable', 'liability'],
            ['2300', 'Payroll deductions payable', 'liability'],
            ['3100', 'Owner equity', 'equity'],
            ['4100', 'Hose assembly and service revenue', 'income'],
            ['4200', 'General trading revenue', 'income'],
            ['5100', 'Payroll expense', 'expense'],
            ['5200', 'Materials expense', 'expense'],
            ['5300', 'Cost of goods sold', 'expense'],
            ['5400', 'Stock adjustment', 'expense'],
        ] as [$code, $name, $type]) {
            DB::table('chart_accounts')->insertOrIgnore([
                'code' => $code, 'name' => $name, 'type' => $type, 'active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
