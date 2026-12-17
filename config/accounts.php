<?php

return [
    'superadmin' => [
        'username' => env('SUPERADMIN_USERNAME'),
        'password' => env('SUPERADMIN_PASSWORD'),
    ],
    'roles' => [
        'admin' => [
            'email' => env('SEED_ADMIN_EMAIL'),
            'password' => env('SEED_ADMIN_PASSWORD'),
            'name' => env('SEED_ADMIN_NAME', 'Payroll Administrator'),
        ],
        'hr_admin' => [
            'email' => env('SEED_HR_EMAIL'),
            'password' => env('SEED_HR_PASSWORD'),
            'name' => env('SEED_HR_NAME', 'HR Administrator'),
        ],
        'it_admin' => [
            'email' => env('SEED_IT_EMAIL'),
            'password' => env('SEED_IT_PASSWORD'),
            'name' => env('SEED_IT_NAME', 'IT Administrator'),
        ],
        'finance_admin' => [
            'email' => env('SEED_FINANCE_EMAIL'),
            'password' => env('SEED_FINANCE_PASSWORD'),
            'name' => env('SEED_FINANCE_NAME', 'Finance Administrator'),
        ],
        'employee' => [
            'email' => env('SEED_EMPLOYEE_EMAIL'),
            'password' => env('SEED_EMPLOYEE_PASSWORD'),
            'name' => env('SEED_EMPLOYEE_NAME', 'Sample Employee'),
        ],
        'manager' => [
            'email' => env('SEED_MANAGER_EMAIL'),
            'password' => env('SEED_MANAGER_PASSWORD'),
            'name' => env('SEED_MANAGER_NAME', 'Sample Manager'),
        ],
    ],
    'employee_profiles' => [
        'employee' => [
            'number' => env('SEED_EMPLOYEE_NUMBER', 'VIA-SEED-001'),
            'department_code' => env('SEED_EMPLOYEE_DEPARTMENT_CODE', 'OPS'),
            'position_code' => env('SEED_EMPLOYEE_POSITION_CODE', 'STAFF'),
        ],
        'manager' => [
            'number' => env('SEED_MANAGER_NUMBER', 'VIA-SEED-MGR-001'),
            'department_code' => env('SEED_MANAGER_DEPARTMENT_CODE', 'HR'),
            'position_code' => env('SEED_MANAGER_POSITION_CODE', 'HR-MGR'),
        ],
    ],
];
