<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->seedAccountFromEnvironment('SEED_ADMIN_EMAIL', 'SEED_ADMIN_PASSWORD', 'SEED_ADMIN_NAME', 'Payroll Administrator', 'admin');
        $this->seedAccountFromEnvironment('SEED_EMPLOYEE_EMAIL', 'SEED_EMPLOYEE_PASSWORD', 'SEED_EMPLOYEE_NAME', 'Sample Employee', 'employee');

        // Seed default deductions
        \App\Models\Deduction::updateOrCreate(['deduction_id' => 1], ['deduction_name' => 'SSS']);
        \App\Models\Deduction::updateOrCreate(['deduction_id' => 2], ['deduction_name' => 'PhilHealth']);
        \App\Models\Deduction::updateOrCreate(['deduction_id' => 3], ['deduction_name' => 'Pag-IBIG']);
        \App\Models\Deduction::updateOrCreate(['deduction_id' => 4], ['deduction_name' => 'Tax']);

        $this->call(GovernmentContributionSeeder::class);
        $this->call(SuperadminSeeder::class);
    }

    private function seedAccountFromEnvironment(
        string $emailKey,
        string $passwordKey,
        string $nameKey,
        string $defaultName,
        string $role
    ): void {
        $email = env($emailKey);
        $password = env($passwordKey);

        if (!$email && !$password) {
            return;
        }

        if (!$email || !$password) {
            throw new RuntimeException("Set both {$emailKey} and {$passwordKey} to seed this account.");
        }

        User::updateOrCreate(
            ['email' => $email],
            [
                'name' => env($nameKey, $defaultName),
                'password' => $password,
                'role' => $role,
            ]
        );
    }
}
