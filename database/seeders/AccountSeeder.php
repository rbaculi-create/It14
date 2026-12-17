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
        foreach (config('accounts.roles', []) as $role => $account) {
            $email = $account['email'] ?? null;
            $password = $account['password'] ?? null;

            if (!$email && !$password) {
                continue;
            }

            if (!$email || !$password) {
                throw new RuntimeException("Set both the email and password for the configured {$role} account.");
            }

            if (strlen($password) < 8) {
                throw new RuntimeException("The configured {$role} account password must be at least 8 characters.");
            }

            $name = $account['name'];
            $user = User::updateOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'password' => $password,
                    'role' => $role,
                ]
            );

            if (in_array($role, ['employee', 'manager'], true)) {
                $this->seedEmployee($user, $name, $role);
            }
        }
    }

    private function seedEmployee(User $user, string $name, string $role): void
    {
        $profile = config("accounts.employee_profiles.{$role}");
        $department = Department::where('department_code', $profile['department_code'])->firstOrFail();
        $position = Position::where('position_code', $profile['position_code'])->firstOrFail();
        $name = trim($name);
        $lastSpace = strrpos($name, ' ');

        if ($lastSpace === false) {
            throw new RuntimeException("The configured {$role} account name must include a first and last name.");
        }

        $employee = Employee::updateOrCreate(
            ['user_id' => $user->id],
            [
                'employee_number' => $profile['number'],
                'department_id' => $department->department_id,
                'position_id' => $position->position_id,
                'created_by' => $user->id,
                'first_name' => substr($name, 0, $lastSpace),
                'last_name' => substr($name, $lastSpace + 1),
                'sex' => null,
                'salary_rate' => $position->basic_salary,
                'hire_date' => now()->toDateString(),
                'employment_status' => 'Regular',
            ]
        );

        $user->forceFill(['employee_id' => $employee->employee_id])->save();
    }
}
