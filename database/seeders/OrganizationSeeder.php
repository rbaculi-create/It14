<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Position;
use Illuminate\Database\Seeder;

class OrganizationSeeder extends Seeder
{
    public function run(): void
    {
        $departments = [
            ['department_code' => 'HR', 'department_name' => 'Human Resources', 'description' => 'Employee and leave administration'],
            ['department_code' => 'FIN', 'department_name' => 'Finance', 'description' => 'Payroll and financial administration'],
            ['department_code' => 'IT', 'department_name' => 'Information Technology', 'description' => 'Systems and account administration'],
            ['department_code' => 'OPS', 'department_name' => 'Operations', 'description' => 'General operations'],
            ['department_code' => 'ADMIN', 'department_name' => 'Administration', 'description' => 'Executive and administrative operations'],
        ];

        foreach ($departments as $department) {
            Department::updateOrCreate(
                ['department_code' => $department['department_code']],
                array_merge($department, ['status' => 'Active'])
            );
        }

        $positions = [
            ['position_code' => 'HR-MGR', 'department_code' => 'HR', 'position_name' => 'HR Manager', 'basic_salary' => 45000],
            ['position_code' => 'FIN-MGR', 'department_code' => 'FIN', 'position_name' => 'Finance Manager', 'basic_salary' => 50000],
            ['position_code' => 'IT-ADMIN', 'department_code' => 'IT', 'position_name' => 'IT Administrator', 'basic_salary' => 45000],
            ['position_code' => 'ADMIN-MGR', 'department_code' => 'ADMIN', 'position_name' => 'Administrator', 'basic_salary' => 50000],
            ['position_code' => 'STAFF', 'department_code' => 'OPS', 'position_name' => 'General Staff', 'basic_salary' => 18000],
        ];

        foreach ($positions as $position) {
            $department = Department::where('department_code', $position['department_code'])->firstOrFail();

            Position::updateOrCreate(
                ['position_code' => $position['position_code']],
                [
                    'department_id' => $department->department_id,
                    'position_name' => $position['position_name'],
                    'description' => $position['position_name'],
                    'basic_salary' => $position['basic_salary'],
                    'status' => 'Active',
                ]
            );
        }
    }
}
