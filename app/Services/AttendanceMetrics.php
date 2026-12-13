<?php

namespace App\Services;

use Carbon\Carbon;

class AttendanceMetrics
{
    public function calculate(string $date, ?string $timeIn, ?string $timeOut): array
    {
        $timeIn = $timeIn ? Carbon::parse($date.' '.$timeIn)->format('H:i:s') : null;
        $timeOut = $timeOut ? Carbon::parse($date.' '.$timeOut)->format('H:i:s') : null;
        $clockIn = $timeIn ? Carbon::parse($date.' '.$timeIn) : null;
        $clockOut = $timeOut ? Carbon::parse($date.' '.$timeOut) : null;
        $targetIn = Carbon::parse($date.' 08:00:00');
        $targetOut = Carbon::parse($date.' 16:00:00');

        return [
            'time_in' => $timeIn,
            'time_out' => $timeOut,
            'status' => $clockIn || $clockOut ? 'Present' : 'Absent',
            'late_minutes' => $clockIn && $clockIn->greaterThan($targetIn)
                ? (int) abs($clockIn->diffInMinutes($targetIn))
                : 0,
            'undertime_minutes' => $clockOut && $clockOut->lessThan($targetOut)
                ? (int) abs($clockOut->diffInMinutes($targetOut))
                : 0,
            'overtime_hours' => $clockOut && $clockOut->greaterThan($targetOut)
                ? round(abs($clockOut->diffInMinutes($targetOut)) / 60, 2)
                : 0,
            'total_hours' => $clockIn && $clockOut
                ? round(abs($clockOut->diffInMinutes($clockIn)) / 60, 2)
                : 0,
        ];
    }
}
