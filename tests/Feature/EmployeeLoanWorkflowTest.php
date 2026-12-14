<?php

use App\Models\Deduction;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\LoanRepayment;
use App\Models\Pagibig;
use App\Models\Payroll;
use App\Models\Philhealth;
use App\Models\Sss;
use App\Models\Tax;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeLoanWorkflowEmployee(): array
{
    $user = User::create([
        'name' => 'Taylor Employee',
        'email' => 'loan-employee@example.test',
        'password' => 'password',
        'role' => 'employee',
    ]);

    $employee = Employee::create([
        'user_id' => $user->id,
        'first_name' => 'Taylor',
        'last_name' => 'Employee',
        'salary_rate' => 15000,
    ]);

    $user->forceFill(['employee_id' => $employee->employee_id])->save();

    return [$user, $employee];
}

function makeLoanWorkflowReviewer(string $role, string $email): User
{
    return User::create([
        'name' => ucfirst(str_replace('_', ' ', $role)),
        'email' => $email,
        'password' => 'password',
        'role' => $role,
    ]);
}

function seedZeroLoanPayrollContributions(): void
{
    Sss::create([
        'sss_range_from' => 0,
        'sss_range_to' => 9999999,
        'monthly_salary_credit' => 0,
        'employee_share' => 0,
        'employer_share' => 0,
        'total_contribution' => 0,
    ]);
    Philhealth::create([
        'salary_from' => 0,
        'salary_to' => 9999999,
        'contribution_rate' => 0,
    ]);
    Pagibig::create([
        'salary_from' => 0,
        'salary_to' => 9999999,
        'employee_rate' => 0,
        'employer_rate' => 0,
        'maximum_contribution' => 100,
    ]);
    Tax::create([
        'salary_from' => 0,
        'salary_to' => 9999999,
        'base_tax' => 0,
        'tax_rate' => 0,
    ]);
}

test('loan requests require HR and Finance approval and can coexist as active loans', function () {
    [$employeeUser] = makeLoanWorkflowEmployee();

    $this->actingAs($employeeUser)
        ->post(route('user.loans.store'), [
            'loan_type' => 'cash_advance',
            'requested_amount' => '1000.00',
            'requested_installments' => 3,
        ])
        ->assertRedirect(route('user.loans.index'));

    $loan = EmployeeLoan::firstOrFail();
    $this->assertSame('pending_hr', $loan->status);
    $this->actingAs($employeeUser)
        ->get(route('user.loans.index'))
        ->assertOk()
        ->assertSee('₱1,000.00');

    $hrUser = makeLoanWorkflowReviewer('hr_admin', 'loan-hr@example.test');
    $this->actingAs($hrUser)
        ->get(route('loans.hr.index'))
        ->assertOk()
        ->assertSee('Taylor Employee');

    $this->actingAs($hrUser)
        ->patch(route('loans.hr.review', $loan), ['decision' => 'approve'])
        ->assertRedirect();
    $this->assertSame('pending_finance', $loan->fresh()->status);

    $financeUser = makeLoanWorkflowReviewer('finance_admin', 'loan-finance@example.test');
    $this->actingAs($financeUser)
        ->get(route('finance_admin.loans.index'))
        ->assertOk()
        ->assertSee('Taylor Employee');

    $this->actingAs($financeUser)
        ->patch(route('finance_admin.loans.review', $loan), [
            'decision' => 'approve',
            'approved_installments' => 3,
        ])
        ->assertRedirect();
    $this->assertSame('approved', $loan->fresh()->status);
    $this->assertSame(0, EmployeeLoan::where('status', 'active')->count());
    $this->actingAs($financeUser)
        ->get(route('finance_admin.loans.index'))
        ->assertOk()
        ->assertSee('Approved — awaiting disbursement');
    $this->actingAs($financeUser)
        ->patch(route('finance_admin.loans.disburse', $loan))
        ->assertRedirect();
    $this->assertSame('active', $loan->fresh()->status);

    $this->actingAs($employeeUser)
        ->post(route('user.loans.store'), [
            'loan_type' => 'loan',
            'requested_amount' => '500.00',
            'requested_installments' => 2,
        ])
        ->assertRedirect(route('user.loans.index'));

    $this->assertDatabaseCount('employee_loans', 2);
    $secondLoan = EmployeeLoan::where('id', '!=', $loan->id)->firstOrFail();

    $this->actingAs($hrUser)
        ->patch(route('loans.hr.review', $secondLoan), ['decision' => 'approve'])
        ->assertRedirect();
    $this->actingAs($financeUser)
        ->patch(route('finance_admin.loans.review', $secondLoan), [
            'decision' => 'approve',
            'approved_installments' => 2,
        ])
        ->assertRedirect();
    $this->actingAs($financeUser)
        ->patch(route('finance_admin.loans.disburse', $secondLoan))
        ->assertRedirect();

    $this->assertSame(2, EmployeeLoan::where('status', 'active')->count());
    $this->actingAs($financeUser)
        ->get(route('finance_admin.loans.index'))
        ->assertOk()
        ->assertSee('Active loan balances')
        ->assertSee('₱1,000.00');
});

test('approved loan installments are deducted once per month on the first payroll and counted when approved', function () {
    seedZeroLoanPayrollContributions();
    [, $employee] = makeLoanWorkflowEmployee();
    $payrollAdmin = makeLoanWorkflowReviewer('admin', 'payroll-admin@example.test');
    $financeUser = makeLoanWorkflowReviewer('finance_admin', 'payroll-finance@example.test');
    $loan = EmployeeLoan::create([
        'employee_id' => $employee->employee_id,
        'loan_type' => 'loan',
        'requested_amount' => '1000.00',
        'requested_installments' => 3,
        'approved_installments' => 3,
        'status' => 'active',
        'disbursed_at' => now(),
        'disbursed_by' => $financeUser->id,
    ]);

    $periods = [
        ['2026-01-01', '2026-01-15', '333.33'],
        ['2026-01-16', '2026-01-31', null],
        ['2026-02-01', '2026-02-15', '333.33'],
        ['2026-02-16', '2026-02-28', null],
        ['2026-03-01', '2026-03-15', '333.34'],
    ];

    foreach ($periods as $index => [$from, $to, $amount]) {
        $response = $this->actingAs($payrollAdmin)
            ->post(route('payroll.run', [
                'employee' => $employee->employee_id,
                'from' => $from,
                'to' => $to,
            ]));

        $response->assertOk();
        $payroll = Payroll::latest('payroll_id')->firstOrFail();
        if ($amount !== null) {
            $this->assertDatabaseHas('payroll_deduction', [
                'payroll_id' => $payroll->payroll_id,
                'deduction_id' => 5,
                'deduction_amount' => $amount,
            ]);
            $this->assertDatabaseHas('loan_repayments', [
                'employee_loan_id' => $loan->id,
                'payroll_id' => $payroll->payroll_id,
                'amount' => $amount,
                'status' => 'pending',
            ]);
        } else {
            $this->assertDatabaseMissing('payroll_deduction', [
                'payroll_id' => $payroll->payroll_id,
                'deduction_id' => 5,
            ]);
            $this->assertDatabaseMissing('loan_repayments', [
                'employee_loan_id' => $loan->id,
                'payroll_id' => $payroll->payroll_id,
            ]);
        }

        if ($index === 0) {
            $this->actingAs($financeUser)
                ->get(route('finance_admin.deductions.loans', [
                    'date_from' => now()->startOfMonth()->toDateString(),
                    'date_to' => now()->endOfMonth()->toDateString(),
                ]))
                ->assertOk()
                ->assertSee('No loan deductions found for the selected period.');

            $this->actingAs($payrollAdmin)
                ->post(route('payroll.run', [
                    'employee' => $employee->employee_id,
                    'from' => $from,
                    'to' => $to,
                ]))
                ->assertStatus(409);

            $this->actingAs($payrollAdmin)
                ->post(route('payroll.run', [
                    'employee' => $employee->employee_id,
                    'from' => '2026-01-16',
                    'to' => '2026-01-31',
                ]))
                ->assertStatus(409);
        }

        $this->actingAs($financeUser)
            ->post(route('finance_admin.payroll.approve', $payroll))
            ->assertRedirect();

        if ($index === 0) {
            $this->actingAs($financeUser)
                ->get(route('finance_admin.deductions.loans', [
                    'date_from' => now()->startOfMonth()->toDateString(),
                    'date_to' => now()->endOfMonth()->toDateString(),
                ]))
                ->assertOk()
                ->assertSee('₱333.33');

            $this->actingAs($payrollAdmin)
                ->post(route('payroll.run', [
                    'employee' => $employee->employee_id,
                    'from' => '2026-02-01',
                    'to' => '2026-02-14',
                ]))
                ->assertStatus(422);
        }
    }

    $this->assertSame('paid', $loan->fresh()->status);
    $this->assertSame(1000.0, $loan->fresh()->paidAmount());
    $this->assertSame(3, LoanRepayment::where('employee_loan_id', $loan->id)->where('status', 'paid')->count());
    $this->assertSame(5, Deduction::findOrFail(5)->deduction_id);
});

test('loan deductions start only after Finance records disbursement', function () {
    seedZeroLoanPayrollContributions();
    [, $employee] = makeLoanWorkflowEmployee();
    $payrollAdmin = makeLoanWorkflowReviewer('admin', 'undisbursed-payroll-admin@example.test');
    $financeUser = makeLoanWorkflowReviewer('finance_admin', 'undisbursed-finance@example.test');
    $loan = EmployeeLoan::create([
        'employee_id' => $employee->employee_id,
        'loan_type' => 'loan',
        'requested_amount' => '1000.00',
        'requested_installments' => 2,
        'approved_installments' => 2,
        'status' => 'approved',
        'finance_reviewed_by' => $financeUser->id,
    ]);

    $firstPayrollResponse = $this->actingAs($payrollAdmin)
        ->post(route('payroll.run', [
            'employee' => $employee->employee_id,
            'from' => '2026-03-01',
            'to' => '2026-03-15',
        ]));
    $firstPayrollResponse->assertOk();
    $firstPayroll = Payroll::latest('payroll_id')->firstOrFail();
    $this->assertDatabaseMissing('payroll_deduction', [
        'payroll_id' => $firstPayroll->payroll_id,
        'deduction_id' => 5,
    ]);

    $this->actingAs($financeUser)
        ->post(route('finance_admin.payroll.approve', $firstPayroll))
        ->assertRedirect();
    $this->actingAs($financeUser)
        ->patch(route('finance_admin.loans.disburse', $loan))
        ->assertRedirect();

    $this->actingAs($payrollAdmin)
        ->post(route('payroll.run', [
            'employee' => $employee->employee_id,
            'from' => '2026-03-16',
            'to' => '2026-03-31',
        ]))
        ->assertOk();

    $secondPayroll = Payroll::latest('payroll_id')->firstOrFail();
    $this->assertDatabaseMissing('payroll_deduction', [
        'payroll_id' => $secondPayroll->payroll_id,
        'deduction_id' => 5,
    ]);
    $this->assertNotNull($loan->fresh()->disbursed_at);
    $this->assertSame($financeUser->id, $loan->fresh()->disbursed_by);

    $this->actingAs($payrollAdmin)
        ->post(route('payroll.run', [
            'employee' => $employee->employee_id,
            'from' => '2026-04-01',
            'to' => '2026-04-15',
        ]))
        ->assertOk();

    $aprilPayroll = Payroll::latest('payroll_id')->firstOrFail();
    $this->assertDatabaseHas('payroll_deduction', [
        'payroll_id' => $aprilPayroll->payroll_id,
        'deduction_id' => 5,
        'deduction_amount' => '500.00',
    ]);
});
