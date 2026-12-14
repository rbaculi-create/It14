<?php

use App\Models\Employee;
use App\Models\Sss;
use App\Models\Philhealth;
use App\Models\Pagibig;
use App\Models\Tax;
use App\Services\PayrollService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('computes payroll contributions correctly', function () {
    // 1. Arrange default brackets/rates
    Sss::create([
        'sss_range_from' => 10000.00,
        'sss_range_to' => 20000.00,
        'monthly_salary_credit' => 15000.00,
        'employee_share' => 675.00,
        'employer_share' => 1425.00,
        'total_contribution' => 2100.00,
    ]);

    Philhealth::create([
        'salary_from' => 10000.00,
        'salary_to' => 20000.00,
        'contribution_rate' => 4.00, // 4%
    ]);

    Pagibig::create([
        'salary_from' => 10000.00,
        'salary_to' => 20000.00,
        'employee_rate' => 2.00, // 2%
        'employer_rate' => 2.00, // 2%
        'maximum_contribution' => 100.00,
    ]);

    Tax::create([
        'salary_from' => 10000.00,
        'salary_to' => 20000.00,
        'base_tax' => 0.00,
        'tax_rate' => 15.00, // 15% on excess of 10000
    ]);

    $employee = new Employee();
    $employee->salary_rate = 15000.00;

    // 2. Act
    $service = new PayrollService();
    $result = $service->compute($employee, 15000.00);

    // 3. Assert
    // SSS
    expect($result['sss']['employee_share'])->toBe(675.00);
    expect($result['sss']['employer_share'])->toBe(1425.00);

    // PhilHealth: 15000 * 4% = 600 total -> 300 employee / 300 employer
    expect($result['philhealth']['employee_share'])->toBe(300.00);
    expect($result['philhealth']['employer_share'])->toBe(300.00);

    // Pag-IBIG: 15000 * 2% = 300, capped at max contribution of 100
    expect($result['pagibig']['employee_share'])->toBe(100.00);
    expect($result['pagibig']['employer_share'])->toBe(100.00);

    // Tax: base_tax (0) + (15000 - 10000) * 15% = 5000 * 0.15 = 750
    expect($result['tax']['employee_share'])->toBe(750.00);
});

test('payroll run creates payroll record and deductions in database', function () {
    // 1. Arrange default brackets/rates
    Sss::create([
        'sss_range_from' => 10000.00,
        'sss_range_to' => 20000.00,
        'monthly_salary_credit' => 15000.00,
        'employee_share' => 675.00,
        'employer_share' => 1425.00,
        'total_contribution' => 2100.00,
    ]);

    Philhealth::create([
        'salary_from' => 10000.00,
        'salary_to' => 20000.00,
        'contribution_rate' => 4.00,
    ]);

    Pagibig::create([
        'salary_from' => 10000.00,
        'salary_to' => 20000.00,
        'employee_rate' => 2.00,
        'employer_rate' => 2.00,
        'maximum_contribution' => 100.00,
    ]);

    Tax::create([
        'salary_from' => 10000.00,
        'salary_to' => 20000.00,
        'base_tax' => 0.00,
        'tax_rate' => 15.00,
    ]);

    // Create an employee
    $employee = Employee::create([
        'first_name' => 'John',
        'last_name' => 'Doe',
        'salary_rate' => 15000.00,
        'sex' => 'Male',
        'employment_status' => 'Regular',
        'marital_status' => 'Single',
    ]);

    // We need to authenticate a user since the route is protected by 'auth' middleware
    $user = \App\Models\User::create([
        'name' => 'Admin User',
        'email' => 'admin@example.com',
        'password' => bcrypt('password'),
        'role' => 'admin',
    ]);

    // Act: Call the post route
    $response = $this->actingAs($user)
        ->post(route('payroll.run', [
            'employee' => $employee->employee_id,
            'from' => '2026-05-01',
            'to' => '2026-05-15',
        ]));

    // Assert
    $response->assertStatus(200);

    // Verify payroll record was created
    $this->assertDatabaseHas('payroll', [
        'employee_id' => $employee->employee_id,
        'basic_salary' => 0.00, // no attendance present status recorded yet
        'net_pay' => -1825.00, // basic salary (0) - total deductions (1825) = -1825.00
    ]);

    // Verify payroll deductions were saved
    $this->assertDatabaseHas('payroll_deduction', [
        'deduction_id' => 1, // SSS
        'deduction_amount' => 675.00,
    ]);
    $this->assertDatabaseHas('payroll_deduction', [
        'deduction_id' => 2, // PhilHealth
        'deduction_amount' => 300.00,
    ]);
    $this->assertDatabaseHas('payroll_deduction', [
        'deduction_id' => 3, // Pag-IBIG
        'deduction_amount' => 100.00,
    ]);
    $this->assertDatabaseHas('payroll_deduction', [
        'deduction_id' => 4, // Tax
        'deduction_amount' => 750.00,
    ]);
});

test('monthly allowance is split between payroll runs and affects withholding tax only', function () {
    Sss::create([
        'sss_range_from' => 0,
        'sss_range_to' => 999999,
        'monthly_salary_credit' => 15000,
        'employee_share' => 675,
        'employer_share' => 1425,
        'total_contribution' => 2100,
    ]);
    Philhealth::create([
        'salary_from' => 0,
        'salary_to' => 999999,
        'contribution_rate' => 4,
    ]);
    Pagibig::create([
        'salary_from' => 0,
        'salary_to' => 999999,
        'employee_rate' => 2,
        'employer_rate' => 2,
        'maximum_contribution' => 100,
    ]);
    Tax::create([
        'salary_from' => 10000,
        'salary_to' => 999999,
        'base_tax' => 0,
        'tax_rate' => 15,
    ]);

    $employee = Employee::create([
        'first_name' => 'Taylor',
        'last_name' => 'Allowance',
        'salary_rate' => 15000,
        'monthly_allowance' => 4001.01,
    ]);
    $admin = \App\Models\User::create([
        'name' => 'Payroll Admin',
        'email' => 'allowance-payroll@example.test',
        'password' => bcrypt('password'),
        'role' => 'admin',
    ]);

    $runPayroll = function (string $from, string $to) use ($employee, $admin) {
        return $this->actingAs($admin)
            ->post(route('payroll.run', [
                'employee' => $employee->employee_id,
                'from' => $from,
                'to' => $to,
            ]))
            ->assertOk()
            ->assertSee('Monthly Allowance (This Pay)');
    };

    $runPayroll('2026-03-01', '2026-03-15')
        ->assertSee('2,000.51');
    $firstPayroll = \App\Models\Payroll::latest('payroll_id')->firstOrFail();
    $this->assertDatabaseHas('payroll', [
        'payroll_id' => $firstPayroll->payroll_id,
        'allowance_amount' => 2000.51,
        'gross_pay' => 2000.51,
    ]);
    $this->assertDatabaseHas('payroll_deduction', [
        'payroll_id' => $firstPayroll->payroll_id,
        'deduction_id' => 1,
        'deduction_amount' => 675,
    ]);
    $this->assertDatabaseHas('payroll_deduction', [
        'payroll_id' => $firstPayroll->payroll_id,
        'deduction_id' => 2,
        'deduction_amount' => 300,
    ]);
    $this->assertDatabaseHas('payroll_deduction', [
        'payroll_id' => $firstPayroll->payroll_id,
        'deduction_id' => 3,
        'deduction_amount' => 100,
    ]);
    $this->assertDatabaseHas('payroll_deduction', [
        'payroll_id' => $firstPayroll->payroll_id,
        'deduction_id' => 4,
        'deduction_amount' => 1350.15,
    ]);

    $runPayroll('2026-03-16', '2026-03-31')
        ->assertSee('2,000.50');
    $secondPayroll = \App\Models\Payroll::latest('payroll_id')->firstOrFail();
    $this->assertDatabaseHas('payroll', [
        'payroll_id' => $secondPayroll->payroll_id,
        'allowance_amount' => 2000.50,
        'gross_pay' => 2000.50,
    ]);
    $this->assertDatabaseHas('payroll_deduction', [
        'payroll_id' => $secondPayroll->payroll_id,
        'deduction_id' => 4,
        'deduction_amount' => 0,
    ]);
});

test('monthly deductions run once, absences reduce basic pay, and second-half late and undertime carry to next first pay', function () {
    Sss::create([
        'sss_range_from' => 0,
        'sss_range_to' => 9999999,
        'monthly_salary_credit' => 15000,
        'employee_share' => 675,
        'employer_share' => 1425,
        'total_contribution' => 2100,
    ]);
    Philhealth::create([
        'salary_from' => 0,
        'salary_to' => 9999999,
        'contribution_rate' => 4,
    ]);
    Pagibig::create([
        'salary_from' => 0,
        'salary_to' => 9999999,
        'employee_rate' => 2,
        'employer_rate' => 2,
        'maximum_contribution' => 100,
    ]);
    Tax::create([
        'salary_from' => 0,
        'salary_to' => 9999999,
        'base_tax' => 0,
        'tax_rate' => 15,
    ]);

    $employee = Employee::create([
        'first_name' => 'Jordan',
        'last_name' => 'Test',
        'salary_rate' => 15000,
    ]);
    $payrollAdmin = \App\Models\User::create([
        'name' => 'Payroll Admin',
        'email' => 'semi-monthly-payroll@example.test',
        'password' => bcrypt('password'),
        'role' => 'admin',
    ]);
    $financeAdmin = \App\Models\User::create([
        'name' => 'Finance Admin',
        'email' => 'semi-monthly-finance@example.test',
        'password' => bcrypt('password'),
        'role' => 'finance_admin',
    ]);
    $loan = \App\Models\EmployeeLoan::create([
        'employee_id' => $employee->employee_id,
        'loan_type' => 'loan',
        'requested_amount' => 600,
        'requested_installments' => 3,
        'approved_installments' => 3,
        'status' => 'active',
    ]);

    foreach ([
        ['2026-01-05', 'Absent', 0, 0],
        ['2026-01-20', 'Absent', 0, 0],
        ['2026-01-21', 'Present', 30, 15],
        ['2026-01-25', 'Day Off', 0, 0],
        ['2026-02-05', 'Absent', 0, 0],
    ] as [$date, $status, $lateMinutes, $undertimeMinutes]) {
        \App\Models\Attendance::create([
            'employee_id' => $employee->employee_id,
            'date' => $date,
            'status' => $status,
            'late_minutes' => $lateMinutes,
            'undertime_minutes' => $undertimeMinutes,
            'overtime_hours' => 0,
            'total_hours' => 0,
        ]);
    }

    $runPayroll = function (string $from, string $to) use ($employee, $payrollAdmin) {
        return $this->actingAs($payrollAdmin)
            ->post(route('payroll.run', [
                'employee' => $employee->employee_id,
                'from' => $from,
                'to' => $to,
            ]))
            ->assertOk();
    };

    $runPayroll('2026-01-01', '2026-01-15');
    $januaryFirst = \App\Models\Payroll::latest('payroll_id')->firstOrFail();
    $this->assertDatabaseHas('payroll_deduction', [
        'payroll_id' => $januaryFirst->payroll_id,
        'deduction_id' => 1,
        'deduction_amount' => 675,
    ]);
    $this->assertDatabaseHas('payroll_deduction', [
        'payroll_id' => $januaryFirst->payroll_id,
        'deduction_id' => 5,
        'deduction_amount' => 200,
    ]);
    $this->assertDatabaseHas('payroll', [
        'payroll_id' => $januaryFirst->payroll_id,
        'basic_salary' => 0,
    ]);
    $this->assertDatabaseMissing('payroll_deduction', [
        'payroll_id' => $januaryFirst->payroll_id,
        'deduction_id' => 6,
    ]);

    $this->actingAs($financeAdmin)
        ->post(route('finance_admin.payroll.approve', $januaryFirst))
        ->assertRedirect();

    $runPayroll('2026-01-16', '2026-01-31');
    $januarySecond = \App\Models\Payroll::latest('payroll_id')->firstOrFail();
    foreach ([1, 2, 3, 4, 7, 8] as $deductionId) {
        $this->assertDatabaseHas('payroll_deduction', [
            'payroll_id' => $januarySecond->payroll_id,
            'deduction_id' => $deductionId,
            'deduction_amount' => 0,
        ]);
    }
    $this->assertDatabaseMissing('payroll_deduction', [
        'payroll_id' => $januarySecond->payroll_id,
        'deduction_id' => 6,
    ]);
    $this->assertDatabaseMissing('payroll_deduction', [
        'payroll_id' => $januarySecond->payroll_id,
        'deduction_id' => 5,
    ]);
    $this->assertSame(0.0, (float) $januarySecond->total_deductions);

    $this->actingAs($financeAdmin)
        ->post(route('finance_admin.payroll.approve', $januarySecond))
        ->assertRedirect();

    $runPayroll('2026-02-01', '2026-02-15');
    $februaryFirst = \App\Models\Payroll::latest('payroll_id')->firstOrFail();
    $minuteRate = (681.82 / 8) / 60;
    $this->assertDatabaseHas('payroll_deduction', [
        'payroll_id' => $februaryFirst->payroll_id,
        'deduction_id' => 5,
        'deduction_amount' => 200,
    ]);
    $this->assertDatabaseMissing('payroll_deduction', [
        'payroll_id' => $februaryFirst->payroll_id,
        'deduction_id' => 6,
    ]);
    $this->assertDatabaseHas('payroll_deduction', [
        'payroll_id' => $februaryFirst->payroll_id,
        'deduction_id' => 7,
        'deduction_amount' => round($minuteRate * 30, 2),
    ]);
    $this->assertDatabaseHas('payroll_deduction', [
        'payroll_id' => $februaryFirst->payroll_id,
        'deduction_id' => 8,
        'deduction_amount' => round($minuteRate * 15, 2),
    ]);
    $this->assertSame(2, \App\Models\LoanRepayment::where('employee_loan_id', $loan->id)->count());
});

test('payroll periods must match one of the two monthly cutoffs', function () {
    $employee = Employee::create([
        'first_name' => 'Casey',
        'last_name' => 'Test',
        'salary_rate' => 15000,
    ]);
    $admin = \App\Models\User::create([
        'name' => 'Payroll Admin',
        'email' => 'payroll-cutoff@example.test',
        'password' => bcrypt('password'),
        'role' => 'admin',
    ]);

    $this->actingAs($admin)
        ->post(route('payroll.run', [
            'employee' => $employee->employee_id,
            'from' => '2026-05-01',
            'to' => '2026-05-31',
        ]))
        ->assertStatus(422);
});
