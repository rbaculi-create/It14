<?php

use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('HR can save and view an employee monthly allowance', function () {
    $hr = User::factory()->create(['role' => 'hr_admin']);
    $employeeUser = User::factory()->create(['role' => 'employee']);
    $employee = Employee::create([
        'user_id' => $employeeUser->id,
        'employee_number' => 'COMP-001',
        'first_name' => 'Test',
        'last_name' => 'Employee',
        'salary_rate' => 18000,
    ]);

    $this->actingAs($hr)
        ->put(route('employees.update', $employee), [
            'email' => $employeeUser->email,
            'first_name' => 'Test',
            'last_name' => 'Employee',
            'salary' => 45000,
            'monthly_allowance' => 4000,
        ])
        ->assertRedirect(route('employees.index'))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('employee', [
        'employee_id' => $employee->employee_id,
        'salary_rate' => 45000,
        'monthly_allowance' => 4000,
    ]);

    $this->actingAs($hr)
        ->get(route('employees.index'))
        ->assertOk()
        ->assertSee('₱4,000.00');
});
