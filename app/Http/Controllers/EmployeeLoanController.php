<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\EmployeeLoan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EmployeeLoanController extends Controller
{
    private const LOAN_TYPES = ['loan', 'cash_advance'];

    public function employeeIndex()
    {
        $employee = Employee::where('user_id', Auth::id())->firstOrFail();
        $loans = EmployeeLoan::with('repayments')
            ->where('employee_id', $employee->employee_id)
            ->latest()
            ->paginate(15);

        return view('user.loans.index', compact('loans'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'loan_type' => ['required', Rule::in(self::LOAN_TYPES)],
            'requested_amount' => ['required', 'numeric', 'gt:0'],
            'requested_installments' => ['required', 'integer', 'min:1'],
        ]);

        $employee = Employee::where('user_id', Auth::id())->firstOrFail();

        EmployeeLoan::create([
            'employee_id' => $employee->employee_id,
            'loan_type' => $validated['loan_type'],
            'requested_amount' => $validated['requested_amount'],
            'requested_installments' => $validated['requested_installments'],
            'status' => 'pending_hr',
        ]);

        return redirect()->route('user.loans.index')
            ->with('success', 'Loan request submitted for HR review.');
    }

    public function hrIndex()
    {
        abort_unless(Auth::user()->role === 'hr_admin', 403);

        $loans = EmployeeLoan::with('employee.department')
            ->where('status', 'pending_hr')
            ->latest()
            ->paginate(20);

        return view('admin.loans.hr_review', compact('loans'));
    }

    public function hrReview(Request $request, EmployeeLoan $loan)
    {
        abort_unless(Auth::user()->role === 'hr_admin', 403);

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'rejection_reason' => ['required_if:decision,reject', 'nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($loan, $validated) {
            $lockedLoan = EmployeeLoan::whereKey($loan->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($lockedLoan->status === 'pending_hr', 409, 'This loan request has already been reviewed by HR.');

            $lockedLoan->update([
                'status' => $validated['decision'] === 'approve' ? 'pending_finance' : 'rejected',
                'rejection_reason' => $validated['decision'] === 'reject' ? $validated['rejection_reason'] : null,
                'hr_reviewed_by' => Auth::id(),
            ]);
        });

        return back()->with('success', 'HR review recorded.');
    }

    public function financeIndex()
    {
        $pendingLoans = EmployeeLoan::with(['employee.department', 'hrReviewer'])
            ->where('status', 'pending_finance')
            ->latest()
            ->paginate(20, ['*'], 'pending_page');

        $approvedLoans = EmployeeLoan::with(['employee.department', 'financeReviewer'])
            ->where('status', 'approved')
            ->latest()
            ->paginate(20, ['*'], 'approved_page');

        $activeLoans = EmployeeLoan::with(['employee.department', 'repayments'])
            ->where('status', 'active')
            ->latest()
            ->paginate(20, ['*'], 'active_page');

        return view('finance_admin.loans.index', compact('pendingLoans', 'approvedLoans', 'activeLoans'));
    }

    public function financeReview(Request $request, EmployeeLoan $loan)
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'approved_installments' => ['required_if:decision,approve', 'nullable', 'integer', 'min:1'],
            'rejection_reason' => ['required_if:decision,reject', 'nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($loan, $validated) {
            $lockedLoan = EmployeeLoan::whereKey($loan->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($lockedLoan->status === 'pending_finance', 409, 'This loan request is not awaiting Finance review.');

            $approved = $validated['decision'] === 'approve';
            $lockedLoan->update([
                'status' => $approved ? 'approved' : 'rejected',
                'approved_installments' => $approved ? $validated['approved_installments'] : null,
                'rejection_reason' => $approved ? null : $validated['rejection_reason'],
                'finance_reviewed_by' => Auth::id(),
            ]);
        });

        return back()->with('success', 'Finance decision recorded.');
    }

    public function markDisbursed(EmployeeLoan $loan)
    {
        DB::transaction(function () use ($loan) {
            $lockedLoan = EmployeeLoan::whereKey($loan->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($lockedLoan->status === 'approved', 409, 'Only approved loans awaiting disbursement can be released.');

            $lockedLoan->update([
                'status' => 'active',
                'disbursed_by' => Auth::id(),
                'disbursed_at' => now(),
            ]);
        });

        return back()->with('success', 'Loan disbursement recorded. Repayments begin with the next eligible payroll period.');
    }
}
