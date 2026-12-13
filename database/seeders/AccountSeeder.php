<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class AccountSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            ['email' => 'SEED_ADMIN_EMAIL', 'password' => 'SEED_ADMIN_PASSWORD', 'name' => 'SEED_ADMIN_NAME', 'default_name' => 'Payroll Administrator', 'role' => 'admin'],
            ['email' => 'SEED_HR_EMAIL', 'password' => 'SEED_HR_PASSWORD', 'name' => 'SEED_HR_NAME', 'default_name' => 'HR Administrator', 'role' => 'hr_admin'],
            ['email' => 'SEED_IT_EMAIL', 'password' => 'SEED_IT_PASSWORD', 'name' => 'SEED_IT_NAME', 'default_name' => 'IT Administrator', 'role' => 'it_admin'],
            ['email' => 'SEED_FINANCE_EMAIL', 'password' => 'SEED_FINANCE_PASSWORD', 'name' => 'SEED_FINANCE_NAME', 'default_name' => 'Finance Administrator', 'role' => 'finance_admin'],
            ['email' => 'SEED_EMPLOYEE_EMAIL', 'password' => 'SEED_EMPLOYEE_PASSWORD', 'name' => 'SEED_EMPLOYEE_NAME', 'default_name' => 'Sample Employee', 'role' => 'employee'],
        ];

        foreach ($accounts as $account) {
            $email = env($account['email']);
            $password = env($account['password']);

            if (!$email && !$password) {
                continue;
            }

            if (!$email || !$password) {
                throw new RuntimeException("Set both {$account['email']} and {$account['password']} to seed this account.");
            }

            if (strlen($password) < 8) {
                throw new RuntimeException("{$account['password']} must be at least 8 characters.");
            }

            $name = env($account['name'], $account['default_name']);
            $user = User::updateOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'password' => $password,
                    'role' => $account['role'],
                ]
            );

            if ($account['role'] === 'employee') {
                $this->seedEmployee($user, $name);
            }
        }
    }

    private function seedEmployee(User $user, string $name): void
    {
        $department = Department::where('department_code', 'OPS')->first();
        $position = Position::where('position_code', 'STAFF')->first();
        $parts = preg_split('/\s+/', trim($name), 2);
        $firstName = $parts[0] ?? 'Sample';
        $lastName = $parts[1] ?? 'Employee';

        $employee = Employee::updateOrCreate(
            ['user_id' => $user->id],
            [
                'employee_number' => env('SEED_EMPLOYEE_NUMBER', 'VIA-SEED-001'),
                'department_id' => $department?->department_id,
                'position_id' => $position?->position_id,
                'created_by' => $user->id,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'sex' => null,
                'salary_rate' => $position?->basic_salary,
                'hire_date' => now()->toDateString(),
                'employment_status' => 'Regular',
            ]
        );

        $user->forceFill(['employee_id' => $employee->employee_id])->save();
    }
}
