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
        $from = $request->input('from', now()->startOfMonth()->toDateString());
        $to   = $request->input('to', now()->endOfMonth()->toDateString());

        $employees = Employee::with(['department', 'position'])->get();

        // Fixed: removed the overwriting second query so date-range filtering works correctly
        $payrolls = Payroll::with(['employee', 'deductions'])
            ->where(function ($query) use ($from, $to) {
                $query->whereBetween('payroll_period_start', [$from, $to])
                      ->orWhereBetween('payroll_period_end', [$from, $to]);
            })
            ->latest()
            ->get();

        return view('admin.employees.payroll_run', compact('employees', 'payrolls'));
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

        return DB::transaction(function () use ($employee, $from, $to, $payrollService) {
            $employee = Employee::whereKey($employee->getKey())->lockForUpdate()->firstOrFail();

            $overlappingPayrollExists = Payroll::where('employee_id', $employee->employee_id)
                ->whereDate('payroll_period_start', '<=', $to)
                ->whereDate('payroll_period_end', '>=', $from)
                ->exists();

            abort_unless(!$overlappingPayrollExists, 409, 'Payroll already exists for an overlapping period.');

            $hasActiveLoans = EmployeeLoan::where('employee_id', $employee->employee_id)
                ->where('status', 'active')
                ->exists();

            if ($hasActiveLoans) {
                $periodStart = \Carbon\Carbon::createFromFormat('Y-m-d', $from);
                $periodEnd = \Carbon\Carbon::createFromFormat('Y-m-d', $to);
                $sameMonth = $periodStart->isSameMonth($periodEnd);
                $isFirstHalf = $sameMonth && $periodStart->day === 1 && $periodEnd->day === 15;
                $isSecondHalf = $sameMonth && $periodStart->day === 16 && $periodEnd->isLastOfMonth();

                abort_unless($isFirstHalf || $isSecondHalf, 422, 'Loan installments require a semi-monthly payroll period (1–15 or 16–month end).');
            }

            $hasUnapprovedLoanRepayment = LoanRepayment::whereHas('loan', function ($query) use ($employee) {
                $query->where('employee_id', $employee->employee_id);
            })->where('status', 'pending')->exists();

            abort_unless(!$hasUnapprovedLoanRepayment, 409, 'Approve the previous payroll before creating another loan repayment.');

            $attendances = Attendance::where('employee_id', $employee->employee_id)
                ->whereBetween('date', [$from, $to])
                ->get();

            $daysWorked = $attendances->filter(fn ($attendance) =>
                strtolower(trim($attendance->status ?? '')) === 'present'
            )->count();
            $absentDays = $attendances->filter(fn ($attendance) =>
                strtolower(trim($attendance->status ?? '')) === 'absent'
            )->count();

            $totalLateMinutes = $attendances->sum('late_minutes');
            $totalUndertimeMinutes = $attendances->sum('undertime_minutes');
            $dailyRate = $employee->daily_rate;
            $basicSalary = $dailyRate * $daysWorked;
            $minuteRate = ($dailyRate / 8) / 60;
            $absenceDeduction = $dailyRate * $absentDays;
            $lateDeduction = $minuteRate * $totalLateMinutes;
            $undertimeDeduction = $minuteRate * $totalUndertimeMinutes;

            $monthlySalary = $employee->salary_rate ?? ($employee->position->basic_salary ?? 0);
            $breakdown = $payrollService->compute($employee, $monthlySalary);
            $sss = $breakdown['sss']['employee_share'] ?? 0;
            $philhealth = $breakdown['philhealth']['employee_share'] ?? 0;
            $pagibig = $breakdown['pagibig']['employee_share'] ?? 0;
            $tax = $breakdown['tax']['employee_share'] ?? 0;

            $loanRepayments = [];
            $loanDeduction = 0.0;
            $activeLoans = EmployeeLoan::where('employee_id', $employee->employee_id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->get();

            foreach ($activeLoans as $loan) {
                $amount = $loan->nextInstallmentAmount();
                if ($amount > 0) {
                    $loanRepayments[] = ['loan' => $loan, 'amount' => $amount];
                    $loanDeduction += $amount;
                }
            }

            $totalDeductions =
                $absenceDeduction +
                $lateDeduction +
                $undertimeDeduction +
                $sss +
                $philhealth +
                $pagibig +
                $tax +
                $loanDeduction;

            $grossPay = $basicSalary;
            $netPay = $grossPay - $totalDeductions;

            $payroll = Payroll::create([
                'employee_id' => $employee->employee_id,
                'payroll_period_start' => $from,
                'payroll_period_end' => $to,
                'payroll_date' => now(),
                'basic_salary' => $basicSalary,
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

            foreach ([1 => $sss, 2 => $philhealth, 3 => $pagibig, 4 => $tax] as $deductionId => $amount) {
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

            return view('user.payslip.payslip', [
                'employee' => $employee,
                'payroll' => $payroll->load('deductions'),
                'breakdown' => $breakdown,
            ]);
        });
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
            $payroll = Payroll::where('employee_id', $employee->employee_id)
                ->where('payroll_id', $payrollId)
                ->first();
        } else {
            $payroll = Payroll::where('employee_id', $employee->employee_id)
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

        $monthlySalary = $employee->salary_rate ?? ($employee->position->basic_salary ?? 0);
        $breakdown     = $payrollService->compute($employee, $monthlySalary);

        return view('user.payslip.payslip', compact('employee', 'payroll', 'breakdown'));
    }

    // ─────────────────────────────────────────────
    //  ADMIN: Preview a payslip
    // ─────────────────────────────────────────────
    public function payslipPreview(Request $request, PayrollService $payrollService)
    {
        $payrollId = $request->query('payroll_id');
        $payroll   = Payroll::with('employee')->findOrFail($payrollId);
        $employee  = $payroll->employee;

        $monthlySalary = $employee->salary_rate ?? ($employee->position->basic_salary ?? 0);
        $breakdown     = $payrollService->compute($employee, $monthlySalary);

        return view('user.payslip.payslip', compact('employee', 'payroll', 'breakdown'));
    }


    public function create(Request $request)
    {
        $from = $request->input('from', now()->startOfMonth()->toDateString());
        $to   = $request->input('to', now()->endOfMonth()->toDateString());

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

    // Fixed: added PayrollService injection in the method signature
    /**
     * Compute and save semi-monthly payroll for a single employee based on 15/30 cutoff period.
     * This replaces the daily-rate-based gross pay with a semi-monthly salary basis.
     * Attendance metrics (days worked, late, undertime, overtime) are restricted to the cutoff period.
     *
     * RATIONALE FOR CHANGES:
     * 1. semiMonthlySalary = Monthly Salary ÷ 2: Standard semi-monthly base earnings for a 15/30 structure.
     * 2. Derived daily, hourly, and per-minute rates are computed using configured working days per month (22 days)
     *    and used strictly to calculate attendance deductions (absences, lates, undertime) and overtime pay.
     * 3. Overtime pay is computed as Overtime Hours × Derived Hourly Rate × 1.25.
     * 4. Gross Pay = Semi-Monthly Salary - Attendance Deductions + Overtime Pay.
     * 5. Total Deductions = Government contributions (SSS + PhilHealth + Pag-IBIG) + Tax.
     * 6. Net Pay = Gross Pay - Total Deductions.
     * 7. Saved basic_salary in database represents the Semi-Monthly base salary.
     */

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
        $breakdown     = $payrollService->compute($employee, $monthlySalary);

        // Attendance deduction sub-totals (derived from stored payroll fields)
        $dailyRate          = $monthlySalary > 0 ? ($monthlySalary / 22) : 0;
        $hourlyRate         = $dailyRate / 8;
        $minuteRate         = $hourlyRate / 60;
        $absenceDeduction   = $dailyRate  * $payroll->absent_days;
        $lateDeduction      = $minuteRate * $payroll->late_minutes;
        $undertimeDeduction = $minuteRate * $payroll->undertime_minutes;
        $attendanceTotal    = $absenceDeduction + $lateDeduction + $undertimeDeduction;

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
            'absenceDeduction'   => $absenceDeduction,
            'lateDeduction'      => $lateDeduction,
            'undertimeDeduction' => $undertimeDeduction,
            'attendanceTotal'    => $attendanceTotal,
        ])->setPaper('a4', 'portrait');

        return $pdf->download($filename);
    }
}
