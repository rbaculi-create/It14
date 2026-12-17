<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Sss;
use App\Models\Philhealth;
use App\Models\Pagibig;
use App\Models\Tax;
use Illuminate\Support\Facades\DB;

class GovernmentContributionSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            Sss::query()->delete();
            Philhealth::query()->delete();
            Pagibig::query()->delete();
            Tax::query()->delete();

            // SSS 2025 table: 5% employee, 10% employer, plus employer-only EC.
            for ($msc = 5000; $msc <= 35000; $msc += 500) {
                $from = $msc === 5000 ? 0 : $msc - 250;
                $to = $msc === 35000 ? 9999999.99 : $msc + 249.99;
                $ec = $msc >= 15000 ? 30 : 10;

                Sss::create([
                    'sss_range_from' => $from,
                    'sss_range_to' => $to,
                    'monthly_salary_credit' => $msc,
                    'employee_share' => $msc * 0.05,
                    'employer_share' => ($msc * 0.10) + $ec,
                ]);
            }

            // PhilHealth Advisory 2026-0042: 5% shared equally, with a PHP 10,000 floor and PHP 100,000 ceiling.
            Philhealth::create([
                'salary_from' => 10000,
                'salary_to' => 100000,
                'contribution_rate' => 5,
            ]);

            // Pag-IBIG Circular 460 raises the fund salary cap to PHP 10,000.
            Pagibig::create([
                'salary_from' => 0,
                'salary_to' => 1500,
                'employee_rate' => 1,
                'employer_rate' => 2,
                'maximum_contribution' => 200,
            ]);
            Pagibig::create([
                'salary_from' => 1500.01,
                'salary_to' => 9999999.99,
                'employee_rate' => 2,
                'employer_rate' => 2,
                'maximum_contribution' => 200,
            ]);

            // BIR monthly withholding tax table effective January 1, 2023.
            foreach ([
                [0, 20833.33, 0, 0],
                [20833.34, 33333.33, 0, 15],
                [33333.34, 66666.67, 1875, 20],
                [66666.68, 166666.67, 8541.67, 25],
                [166666.68, 666666.67, 33541.67, 30],
                [666666.68, 9999999.99, 183541.67, 35],
            ] as [$from, $to, $baseTax, $rate]) {
                Tax::create([
                    'salary_from' => $from,
                    'salary_to' => $to,
                    'base_tax' => $baseTax,
                    'tax_rate' => $rate,
                ]);
            }
        });
    }
}
