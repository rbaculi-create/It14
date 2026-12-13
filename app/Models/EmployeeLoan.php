<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeLoan extends Model
{
    protected $fillable = [
        'employee_id',
        'loan_type',
        'requested_amount',
        'requested_installments',
        'approved_installments',
        'status',
        'rejection_reason',
        'hr_reviewed_by',
        'finance_reviewed_by',
        'disbursed_at',
        'disbursed_by',
    ];

    protected function casts(): array
    {
        return [
            'requested_amount' => 'decimal:2',
            'disbursed_at' => 'datetime',
        ];
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'employee_id');
    }

    public function repayments()
    {
        return $this->hasMany(LoanRepayment::class, 'employee_loan_id');
    }

    public function hrReviewer()
    {
        return $this->belongsTo(User::class, 'hr_reviewed_by');
    }

    public function financeReviewer()
    {
        return $this->belongsTo(User::class, 'finance_reviewed_by');
    }

    public function disbursedBy()
    {
        return $this->belongsTo(User::class, 'disbursed_by');
    }

    public function paidAmount(): float
    {
        return (float) $this->repayments()->where('status', 'paid')->sum('amount');
    }

    public function pendingDeductionAmount(): float
    {
        return (float) $this->repayments()->where('status', 'pending')->sum('amount');
    }

    public function remainingBalance(): float
    {
        return max(0, (float) $this->requested_amount - $this->paidAmount());
    }

    public function nextInstallmentAmount(): float
    {
        if ($this->status !== 'active' || ! $this->approved_installments) {
            return 0;
        }

        $repayments = $this->repayments();
        $scheduledCount = (clone $repayments)->count();
        $scheduledAmount = (float) (clone $repayments)->sum('amount');
        $installmentsRemaining = $this->approved_installments - $scheduledCount;
        $balanceToSchedule = max(0, (float) $this->requested_amount - $scheduledAmount);

        if ($installmentsRemaining <= 0 || $balanceToSchedule <= 0) {
            return 0;
        }

        if ($installmentsRemaining === 1) {
            return round($balanceToSchedule, 2);
        }

        return min(
            round((float) $this->requested_amount / $this->approved_installments, 2),
            round($balanceToSchedule, 2)
        );
    }
}
