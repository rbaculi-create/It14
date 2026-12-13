<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AllowanceClaim extends Model
{
    protected $fillable = [
        'employee_id',
        'category',
        'claim_date',
        'amount',
        'description',
        'receipt_path',
        'status',
        'rejection_reason',
        'hr_reviewed_by',
        'finance_reviewed_by',
    ];

    protected function casts(): array
    {
        return [
            'claim_date' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'employee_id');
    }

    public function hrReviewer()
    {
        return $this->belongsTo(User::class, 'hr_reviewed_by');
    }

    public function financeReviewer()
    {
        return $this->belongsTo(User::class, 'finance_reviewed_by');
    }
}
