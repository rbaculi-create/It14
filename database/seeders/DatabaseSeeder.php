<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Seed default deductions
        \App\Models\Deduction::updateOrCreate(['deduction_id' => 1], ['deduction_name' => 'SSS']);
        \App\Models\Deduction::updateOrCreate(['deduction_id' => 2], ['deduction_name' => 'PhilHealth']);
        \App\Models\Deduction::updateOrCreate(['deduction_id' => 3], ['deduction_name' => 'Pag-IBIG']);
        \App\Models\Deduction::updateOrCreate(['deduction_id' => 4], ['deduction_name' => 'Tax']);
        \App\Models\Deduction::updateOrCreate(['deduction_id' => 5], ['deduction_name' => 'Loan/Cash Advance']);
        \App\Models\Deduction::updateOrCreate(['deduction_id' => 7], ['deduction_name' => 'Late']);
        \App\Models\Deduction::updateOrCreate(['deduction_id' => 8], ['deduction_name' => 'Undertime']);

        $this->call(OrganizationSeeder::class);
        $this->call(GovernmentContributionSeeder::class);
        $this->call(AccountSeeder::class);
        $this->call(SuperadminSeeder::class);
    }
}
