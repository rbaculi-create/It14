<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendanceAppeal extends Model
{
    protected $primaryKey = 'appeal_id';

    protected $fillable = [
        'attendance_id',
        'employee_id',
        'submitted_by',
        'employee_authorized_at',
        'reason',
        'status',
        'original_time_in',
        'original_time_out',
        'corrected_time_in',
        'corrected_time_out',
        'reviewed_by',
        'reviewed_at',
        'resolution_notes',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
            'employee_authorized_at' => 'datetime',
        ];
    }

    public function attendance()
    {
        return $this->belongsTo(Attendance::class, 'attendance_id', 'attendance_id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'employee_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function submitter()
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }
}
