<?php

namespace App\Http\Controllers;

use App\Models\AllowanceClaim;
use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AllowanceClaimController extends Controller
{
    private const CATEGORIES = [
        'Transportation',
        'Meals',
        'Accommodation',
        'Communication',
        'Other',
    ];

    public function employeeIndex()
    {
        $employee = Employee::where('user_id', Auth::id())->firstOrFail();
        $claims = AllowanceClaim::where('employee_id', $employee->employee_id)
            ->latest()
            ->paginate(15);

        return view('user.allowance_claims.index', [
            'claims' => $claims,
            'categories' => self::CATEGORIES,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'category' => ['required', Rule::in(self::CATEGORIES)],
            'claim_date' => ['required', 'date', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'description' => ['required', 'string', 'max:2000'],
            'receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        $employee = Employee::where('user_id', Auth::id())->firstOrFail();
        $receiptPath = $request->file('receipt')->store('allowance-receipts', 'local');

        if ($receiptPath === false) {
            throw new RuntimeException('Unable to store the required allowance receipt.');
        }

        $claim = null;

        try {
            $claim = DB::transaction(fn () => AllowanceClaim::create([
                'employee_id' => $employee->employee_id,
                'category' => $validated['category'],
                'claim_date' => $validated['claim_date'],
                'amount' => $validated['amount'],
                'description' => $validated['description'],
                'receipt_path' => $receiptPath,
                'status' => 'pending_hr',
            ]));
        } finally {
            if (! $claim) {
                Storage::disk('local')->delete($receiptPath);
            }
        }

        return redirect()->route('user.allowance_claims.index')
            ->with('success', 'Allowance claim submitted for HR review.');
    }

    public function hrIndex()
    {
        abort_unless(Auth::user()->role === 'hr_admin', 403);

        $claims = AllowanceClaim::with(['employee.department'])
            ->where('status', 'pending_hr')
            ->latest()
            ->paginate(20);

        return view('admin.allowance_claims.hr_review', compact('claims'));
    }

    public function hrReview(Request $request, AllowanceClaim $claim)
    {
        abort_unless(Auth::user()->role === 'hr_admin', 403);

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'rejection_reason' => ['required_if:decision,reject', 'nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($claim, $validated) {
            $lockedClaim = AllowanceClaim::whereKey($claim->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($lockedClaim->status === 'pending_hr', 409, 'This claim has already been reviewed by HR.');

            $lockedClaim->update([
                'status' => $validated['decision'] === 'approve' ? 'pending_finance' : 'rejected',
                'rejection_reason' => $validated['decision'] === 'reject' ? $validated['rejection_reason'] : null,
                'hr_reviewed_by' => Auth::id(),
            ]);
        });

        return back()->with('success', 'HR review recorded.');
    }

    public function financePending()
    {
        $claims = AllowanceClaim::with(['employee.department', 'hrReviewer'])
            ->where('status', 'pending_finance')
            ->latest()
            ->paginate(20);

        return view('finance_admin.allowances.pending', compact('claims'));
    }

    public function financeApproved()
    {
        $claims = AllowanceClaim::with(['employee.department', 'hrReviewer', 'financeReviewer'])
            ->where('status', 'approved')
            ->latest()
            ->paginate(20);

        return view('finance_admin.allowances.approved', compact('claims'));
    }

    public function financeReview(Request $request, AllowanceClaim $claim)
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'rejection_reason' => ['required_if:decision,reject', 'nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($claim, $validated) {
            $lockedClaim = AllowanceClaim::whereKey($claim->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($lockedClaim->status === 'pending_finance', 409, 'This claim is not awaiting finance review.');

            $lockedClaim->update([
                'status' => $validated['decision'] === 'approve' ? 'approved' : 'rejected',
                'rejection_reason' => $validated['decision'] === 'reject' ? $validated['rejection_reason'] : null,
                'finance_reviewed_by' => Auth::id(),
            ]);
        });

        return back()->with('success', 'Finance decision recorded.');
    }

    public function receipt(AllowanceClaim $claim): StreamedResponse
    {
        $user = Auth::user();
        $isOwner = $user->employee?->employee_id === $claim->employee_id;
        $canReview = in_array($user->role, ['admin', 'hr_admin', 'finance_admin'], true);

        abort_unless($isOwner || $canReview, 403);
        abort_unless(Storage::disk('local')->exists($claim->receipt_path), 404);

        return Storage::disk('local')->download(
            $claim->receipt_path,
            "allowance-claim-{$claim->getKey()}.".pathinfo($claim->receipt_path, PATHINFO_EXTENSION)
        );
    }
}
