<?php

use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use Database\Seeders\AccountSeeder;
use Database\Seeders\OrganizationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('configured role accounts are created and employee and manager profiles are linked', function () {
    config([
        'accounts.roles' => [
            'admin' => [
                'email' => 'payroll-admin@example.test',
                'password' => 'PayrollAdmin!2026',
                'name' => 'Payroll Administrator',
            ],
            'employee' => [
                'email' => 'employee@example.test',
                'password' => 'EmployeeUser!2026',
                'name' => 'Rey Jhoniel Baculi',
            ],
            'manager' => [
                'email' => 'manager@example.test',
                'password' => 'ManagerUser!2026',
                'name' => 'Jamie Manager',
            ],
        ],
        'accounts.employee_profiles' => [
            'employee' => [
                'number' => 'TEST-EMP-001',
                'department_code' => 'OPS',
                'position_code' => 'STAFF',
            ],
            'manager' => [
                'number' => 'TEST-MGR-001',
                'department_code' => 'HR',
                'position_code' => 'HR-MGR',
            ],
        ],
    ]);

    $this->seed(OrganizationSeeder::class);
    $this->seed(AccountSeeder::class);

    $employeeUser = User::where('email', 'employee@example.test')->firstOrFail();
    $employee = Employee::where('user_id', $employeeUser->id)->firstOrFail();
    $managerUser = User::where('email', 'manager@example.test')->firstOrFail();
    $manager = Employee::where('user_id', $managerUser->id)->firstOrFail();

    expect($employeeUser->role)->toBe('employee')
        ->and(Hash::check('EmployeeUser!2026', $employeeUser->password))->toBeTrue()
        ->and($employee->first_name)->toBe('Rey Jhoniel')
        ->and($employee->last_name)->toBe('Baculi')
        ->and($employee->department_id)->toBe(Department::where('department_code', 'OPS')->value('department_id'))
        ->and($employee->position_id)->toBe(Position::where('position_code', 'STAFF')->value('position_id'))
        ->and($managerUser->role)->toBe('manager')
        ->and($manager->department_id)->toBe(Department::where('department_code', 'HR')->value('department_id'))
        ->and(User::where('role', 'admin')->count())->toBe(1);
});
