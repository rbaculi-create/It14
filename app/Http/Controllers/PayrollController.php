<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Employee;
use App\Models\Attendance;
use App\Models\Payroll;
use App\Models\Payroll_Deduction as PayrollDeduction;
use App\Models\EmployeeLoan;
use App\Models\LoanRepayment;
use App\Services\PayrollService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PayrollController extends Controller
{
    public function index(Request $request)
    {
        $today = now();
        $defaultPeriodStart = $today->day <= 15
            ? $today->copy()->startOfMonth()
            : $today->copy()->day(16);
        $defaultPeriodEnd = $today->day <= 15
            ? $today->copy()->day(15)
            : $today->copy()->endOfMonth();
        $from = $request->input('from', $defaultPeriodStart->toDateString());
        $to = $request->input('to', $defaultPeriodEnd->toDateString());

        $employees = Employee::with(['department', 'position'])->get();

        // Fixed: removed the overwriting second query so date-range filtering works correctly
        $payrolls = Payroll::with(['employee', 'deductions'])
            ->where(function ($query) use ($from, $to) {
                $query->whereBetween('payroll_period_start', [$from, $to])
                      ->orWhereBetween('payroll_period_end', [$from, $to]);
            })
            ->latest()
            ->get();

        return view('admin.employees.payroll_run', compact('employees', 'payrolls', 'from', 'to'));
    }

    public function generate(Request $request)
    {
        $request->validate([
            'from' => 'required|date',
            'to'   => 'required|date',
        ]);

        $from = $request->from;
        $to   = $request->to;

        $employees = Employee::where('status', 'active')->get();

        return view('admin.employees.payroll_run', compact('employees', 'from', 'to'));
    }

    // Fixed: added PayrollService injection in the method signature
    public function runForEmployee(Employee $employee, $from, $to, PayrollService $payrollService)
    {
        Validator::make(
            ['from' => $from, 'to' => $to],
            [
                'from' => ['required', 'date_format:Y-m-d'],
                'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            ]
        )->validate();

        $periodStart = \Carbon\Carbon::createFromFormat('Y-m-d', $from);
        $periodEnd = \Carbon\Carbon::createFromFormat('Y-m-d', $to);
        $sameMonth = $periodStart->isSameMonth($periodEnd);
        $isFirstPay = $sameMonth && $periodStart->day === 1 && $periodEnd->day === 15;
        $isSecondPay = $sameMonth && $periodStart->day === 16 && $periodEnd->isLastOfMonth();

        abort_unless(
            $isFirstPay || $isSecondPay,
            422,
            'Payroll periods must be the 1st–15th or the 16th–month end.'
        );

        return DB::transaction(function () use ($employee, $from, $to, $payrollService, $isFirstPay) {
            $employee = Employee::whereKey($employee->getKey())->lockForUpdate()->firstOrFail();

            $overlappingPayrollExists = Payroll::where('employee_id', $employee->employee_id)
                ->whereDate('payroll_period_start', '<=', $to)
                ->whereDate('payroll_period_end', '>=', $from)
                ->exists();

            abort_unless(!$overlappingPayrollExists, 409, 'Payroll already exists for an overlapping period.');

            $hasUnapprovedLoanRepayment = LoanRepayment::whereHas('loan', function ($query) use ($employee) {
                $query->where('employee_id', $employee->employee_id);
            })->where('status', 'pending')->exists();

            abort_unless(!$hasUnapprovedLoanRepayment, 409, 'Approve the previous payroll before creating another loan repayment.');

            $attendances = Attendance::where('employee_id', $employee->employee_id)
                ->whereBetween('date', [$from, $to])
                ->get();

            $attendanceToDeduct = $isFirstPay ? $attendances : collect();
            if ($isFirstPay) {
                $previousMonth = \Carbon\Carbon::createFromFormat('Y-m-d', $from)->subMonth();
                $previousSecondHalf = Attendance::where('employee_id', $employee->employee_id)
                    ->whereBetween('date', [
                        $previousMonth->copy()->day(16)->toDateString(),
                        $previousMonth->copy()->endOfMonth()->toDateString(),
                    ])
                    ->get();
                $attendanceToDeduct = $attendanceToDeduct->concat($previousSecondHalf);
            }

            $daysWorked = $attendances->filter(fn ($attendance) =>
                strtolower(trim($attendance->status ?? '')) === 'present'
            )->count();
            $totalLateMinutes = $attendanceToDeduct->sum('late_minutes');
            $totalUndertimeMinutes = $attendanceToDeduct->sum('undertime_minutes');
            $dailyRate = $employee->daily_rate;
            $basicSalary = $dailyRate * $daysWorked;
            $minuteRate = ($dailyRate / 8) / 60;
            $lateDeduction = round($minuteRate * $totalLateMinutes, 2);
            $undertimeDeduction = round($minuteRate * $totalUndertimeMinutes, 2);

            $monthlySalary = $employee->salary_rate ?? ($employee->position->basic_salary ?? 0);
            $monthlyAllowance = max(0, (float) ($employee->monthly_allowance ?? 0));
            $firstPayAllowance = round($monthlyAllowance / 2, 2);
            $allowanceAmount = $isFirstPay
                ? $firstPayAllowance
                : round($monthlyAllowance - $firstPayAllowance, 2);
            $monthlyBreakdown = $payrollService->compute(
                $employee,
                $monthlySalary,
                $monthlySalary + $monthlyAllowance
            );
            $sss = $isFirstPay ? ($monthlyBreakdown['sss']['employee_share'] ?? 0) : 0;
            $philhealth = $isFirstPay ? ($monthlyBreakdown['philhealth']['employee_share'] ?? 0) : 0;
            $pagibig = $isFirstPay ? ($monthlyBreakdown['pagibig']['employee_share'] ?? 0) : 0;
            $tax = $isFirstPay ? ($monthlyBreakdown['tax']['employee_share'] ?? 0) : 0;

            $loanRepayments = [];
            $loanDeduction = 0.0;
            $activeLoans = $isFirstPay
                ? EmployeeLoan::where('employee_id', $employee->employee_id)
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->get()
                : collect();

            foreach ($activeLoans as $loan) {
                $amount = $loan->nextInstallmentAmount();
                if ($amount > 0) {
                    $loanRepayments[] = ['loan' => $loan, 'amount' => $amount];
                    $loanDeduction += $amount;
                }
            }

            $totalDeductions =
                $lateDeduction +
                $undertimeDeduction +
                $sss +
                $philhealth +
                $pagibig +
                $tax +
                $loanDeduction;

            $grossPay = $basicSalary + $allowanceAmount;
            $netPay = $grossPay - $totalDeductions;

            $payroll = Payroll::create([
                'employee_id' => $employee->employee_id,
                'payroll_period_start' => $from,
                'payroll_period_end' => $to,
                'payroll_date' => now(),
                'basic_salary' => $basicSalary,
                'allowance_amount' => $allowanceAmount,
                'overtime_pay' => 0,
                'gross_pay' => $grossPay,
                'total_deductions' => $totalDeductions,
                'net_pay' => $netPay,
            ]);

            \App\Models\Deduction::firstOrCreate(['deduction_id' => 1], ['deduction_name' => 'SSS']);
            \App\Models\Deduction::firstOrCreate(['deduction_id' => 2], ['deduction_name' => 'PhilHealth']);
            \App\Models\Deduction::firstOrCreate(['deduction_id' => 3], ['deduction_name' => 'Pag-IBIG']);
            \App\Models\Deduction::firstOrCreate(['deduction_id' => 4], ['deduction_name' => 'Tax']);
            \App\Models\Deduction::firstOrCreate(['deduction_id' => 5], ['deduction_name' => 'Loan/Cash Advance']);
            \App\Models\Deduction::firstOrCreate(['deduction_id' => 7], ['deduction_name' => 'Late']);
            \App\Models\Deduction::firstOrCreate(['deduction_id' => 8], ['deduction_name' => 'Undertime']);

            foreach ([
                1 => $sss,
                2 => $philhealth,
                3 => $pagibig,
                4 => $tax,
                7 => $lateDeduction,
                8 => $undertimeDeduction,
            ] as $deductionId => $amount) {
                PayrollDeduction::create([
                    'payroll_id' => $payroll->payroll_id,
                    'deduction_id' => $deductionId,
                    'deduction_amount' => $amount,
                ]);
            }

            if ($loanDeduction > 0) {
                PayrollDeduction::create([
                    'payroll_id' => $payroll->payroll_id,
                    'deduction_id' => 5,
                    'deduction_amount' => $loanDeduction,
                ]);
            }

            foreach ($loanRepayments as $repayment) {
                LoanRepayment::create([
                    'employee_loan_id' => $repayment['loan']->id,
                    'payroll_id' => $payroll->payroll_id,
                    'amount' => $repayment['amount'],
                    'status' => 'pending',
                ]);
            }

            $payroll->load('deductions');
            $breakdown = $this->payslipBreakdown($payroll, $employee, $payrollService);
            $attendanceDeductions = $this->payslipAttendanceDeductions($payroll, $employee);

            return view('user.payslip.payslip', [
                'employee' => $employee,
                'payroll' => $payroll,
                'breakdown' => $breakdown,
                'attendanceDeductions' => $attendanceDeductions,
            ]);
        });
    }

    private function payslipBreakdown(Payroll $payroll, Employee $employee, PayrollService $payrollService): array
    {
        $monthlySalary = $employee->salary_rate ?? ($employee->position->basic_salary ?? 0);
        $breakdown = $payrollService->compute($employee, $monthlySalary);
        $payroll->loadMissing('deductions');

        foreach ([
            'sss' => 1,
            'philhealth' => 2,
            'pagibig' => 3,
            'tax' => 4,
        ] as $key => $deductionId) {
            $deduction = $payroll->deductions->firstWhere('deduction_id', $deductionId);
            $employeeShare = (float) ($deduction?->deduction_amount ?? 0);
            $employerShare = $employeeShare > 0
                ? (float) ($breakdown[$key]['employer_share'] ?? 0)
                : 0.0;

            $breakdown[$key]['employee_share'] = $employeeShare;
            $breakdown[$key]['employer_share'] = $employerShare;
            $breakdown[$key]['total'] = $employeeShare + $employerShare;
        }

        return $breakdown;
    }

    private function payslipAttendanceDeductions(Payroll $payroll, Employee $employee): array
    {
        $payroll->loadMissing('deductions');
        $dailyRate = $employee->daily_rate;
        $minuteRate = ($dailyRate / 8) / 60;

        $late = $payroll->deductions->firstWhere('deduction_id', 7);
        $undertime = $payroll->deductions->firstWhere('deduction_id', 8);

        $attendanceDeductionsRecorded = $late !== null || $undertime !== null;
        $absenceAmount = $attendanceDeductionsRecorded
            ? 0.0
            : round($dailyRate * $payroll->absent_days, 2);
        $lateAmount = $late
            ? (float) $late->deduction_amount
            : round($minuteRate * $payroll->late_minutes, 2);
        $undertimeAmount = $undertime
            ? (float) $undertime->deduction_amount
            : round($minuteRate * $payroll->undertime_minutes, 2);

        return [
            'absence' => $absenceAmount,
            'show_absence' => !$attendanceDeductionsRecorded,
            'late' => $lateAmount,
            'undertime' => $undertimeAmount,
            'total' => $absenceAmount + $lateAmount + $undertimeAmount,
        ];
    }

    // ─────────────────────────────────────────────
    //  USER: View own payslip
    // ─────────────────────────────────────────────
    public function myPayslip(Request $request, PayrollService $payrollService)
    {
        $employee = Auth::user()->employee;

        if (!$employee) {
            return view('user.payslip.payslip', [
                'error'     => 'No employee record found for your account. Please contact admin.',
                'employee'  => null,
                'payroll'   => null,
                'breakdown' => null,
            ]);
        }

        // Get specific or latest payroll
        $payrollId = $request->query('payroll_id');
        if ($payrollId) {
            $payroll = Payroll::with('deductions')->where('employee_id', $employee->employee_id)
                ->where('payroll_id', $payrollId)
                ->first();
        } else {
            $payroll = Payroll::with('deductions')->where('employee_id', $employee->employee_id)
                ->latest('payroll_period_end')
                ->first();
        }

        if (!$payroll) {
            return view('user.payslip.payslip', [
                'error'     => 'No payslip found for your account. Please wait for the admin to process your payroll.',
                'employee'  => $employee,
                'payroll'   => null,
                'breakdown' => null,
            ]);
        }

        $breakdown = $this->payslipBreakdown($payroll, $employee, $payrollService);
        $attendanceDeductions = $this->payslipAttendanceDeductions($payroll, $employee);

        return view('user.payslip.payslip', compact('employee', 'payroll', 'breakdown', 'attendanceDeductions'));
    }

    // ─────────────────────────────────────────────
    //  ADMIN: Preview a payslip
    // ─────────────────────────────────────────────
    public function payslipPreview(Request $request, PayrollService $payrollService)
    {
        $payrollId = $request->query('payroll_id');
        $payroll   = Payroll::with(['employee', 'deductions'])->findOrFail($payrollId);
        $employee  = $payroll->employee;

        $breakdown = $this->payslipBreakdown($payroll, $employee, $payrollService);
        $attendanceDeductions = $this->payslipAttendanceDeductions($payroll, $employee);

        return view('user.payslip.payslip', compact('employee', 'payroll', 'breakdown', 'attendanceDeductions'));
    }


    public function create(Request $request)
    {
        $today = now();
        $defaultPeriodStart = $today->day <= 15
            ? $today->copy()->startOfMonth()
            : $today->copy()->day(16);
        $defaultPeriodEnd = $today->day <= 15
            ? $today->copy()->day(15)
            : $today->copy()->endOfMonth();
        $from = $request->input('from', $defaultPeriodStart->toDateString());
        $to = $request->input('to', $defaultPeriodEnd->toDateString());

        $employees = Employee::with(['department', 'position'])->get();

        $payrolls = Payroll::with(['employee', 'deductions'])
            ->where(function ($query) use ($from, $to) {
                $query->whereBetween('payroll_period_start', [$from, $to])
                      ->orWhereBetween('payroll_period_end', [$from, $to]);
            })
            ->latest()
            ->get();

        return view('finance admin.payroll.create', compact('employees', 'payrolls', 'from', 'to'));
    }

    public function history(Request $request)
    {
        $from = $request->input('from', now()->subMonths(3)->startOfMonth()->toDateString());
        $to   = $request->input('to', now()->endOfMonth()->toDateString());

        $payrolls = Payroll::with(['employee', 'deductions'])
            ->where(function ($query) use ($from, $to) {
                $query->whereBetween('payroll_period_start', [$from, $to])
                      ->orWhereBetween('payroll_period_end', [$from, $to]);
            })
            ->latest()
            ->paginate(20);

        return view('finance admin.payroll.history', compact('payrolls', 'from', 'to'));
    }

    // ─────────────────────────────────────────────
    //  FINANCE ADMIN: Pending Approvals
    // ─────────────────────────────────────────────

    public function pendingApprovals(Request $request)
    {
        $payrolls = Payroll::with(['employee', 'deductions'])
            ->where('status', 'pending')
            ->latest()
            ->paginate(20);

        return view('finance admin.payroll.pending-approvals', compact('payrolls'));
    }

    // ─────────────────────────────────────────────
    //  FINANCE ADMIN: Discrepancy Review
    // ─────────────────────────────────────────────

    public function discrepancyReview(Request $request)
    {
        $payrolls = Payroll::with(['employee', 'deductions'])
            ->where('status', 'flagged')
            ->latest()
            ->paginate(20);

        return view('finance admin.payroll.discrepancy-review', compact('payrolls'));
    }

    public function approve(Payroll $payroll)
    {
        DB::transaction(function () use ($payroll) {
            $lockedPayroll = Payroll::whereKey($payroll->getKey())->lockForUpdate()->firstOrFail();
            abort_unless(in_array($lockedPayroll->status, ['pending', 'flagged'], true), 409, 'This payroll cannot be approved from its current status.');

            $lockedPayroll->update(['status' => 'approved']);

            $repayments = $lockedPayroll->loanRepayments()->where('status', 'pending')->get();
            foreach ($repayments as $repayment) {
                $repayment->update(['status' => 'paid']);
                $loan = $repayment->loan;

                if ($loan && $loan->paidAmount() >= (float) $loan->requested_amount - 0.01) {
                    $loan->update(['status' => 'paid']);
                }
            }
        });

        return back()->with('success', 'Payroll run approved successfully.');
    }

    public function flag(Payroll $payroll)
    {
        $payroll->update(['status' => 'flagged']);
        return back()->with('success', 'Payroll run flagged for discrepancy.');
    }

    // ─────────────────────────────────────────────
    //  PDF DOWNLOAD: Generate and stream payslip PDF
    // ─────────────────────────────────────────────

    public function downloadPayslipPdf(Payroll $payroll, PayrollService $payrollService)
    {
        // Load all required relationships
        $payroll->load(['employee.department', 'employee.position', 'deductions']);
        $employee = $payroll->employee;

        if (!$employee) {
            abort(404, 'Employee record not found for this payroll.');
        }

        // Ownership + approval check for employees
        if (!in_array(Auth::user()->role, ['admin', 'hr_admin', 'finance_admin'], true)) {
            $authEmployee = Auth::user()->employee;
            if (!$authEmployee || $authEmployee->employee_id !== $employee->employee_id) {
                abort(403, 'You are not authorized to download this payslip.');
            }
            // Employees can only download approved payslips
            if ($payroll->status !== 'approved') {
                abort(403, 'This payslip has not been approved yet. Please wait for finance admin approval before downloading.');
            }
        }

        // Compute government contributions breakdown (does not alter payroll data)
        $monthlySalary = $employee->salary_rate ?? ($employee->position->basic_salary ?? 0);
        $breakdown = $this->payslipBreakdown($payroll, $employee, $payrollService);
        $attendanceDeductions = $this->payslipAttendanceDeductions($payroll, $employee);

        // Build file name
        $empName       = str_replace(' ', '_', $employee->name);
        $periodStart   = \Carbon\Carbon::parse($payroll->payroll_period_start)->format('Y-m-d');
        $periodEnd     = \Carbon\Carbon::parse($payroll->payroll_period_end)->format('Y-m-d');
        $filename      = "Payslip_{$empName}_{$periodStart}_to_{$periodEnd}.pdf";

        // Render PDF blade and download
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('user.payslip.pdf', [
            'employee'           => $employee,
            'payroll'            => $payroll,
            'breakdown'          => $breakdown,
            'monthlySalary'      => $monthlySalary,
            'absenceDeduction'   => $attendanceDeductions['absence'],
            'showAbsenceDeduction' => $attendanceDeductions['show_absence'],
            'lateDeduction'      => $attendanceDeductions['late'],
            'undertimeDeduction' => $attendanceDeductions['undertime'],
            'attendanceTotal'    => $attendanceDeductions['total'],
        ])->setPaper('a4', 'portrait');

        return $pdf->download($filename);
    }
}
