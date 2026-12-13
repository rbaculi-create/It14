<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\AttendanceAppeal;
use App\Services\AttendanceMetrics;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AttendanceAppealController extends Controller
{
    public function index()
    {
        $appeals = AttendanceAppeal::with(['attendance.employee', 'employee', 'reviewer', 'submitter'])
            ->latest()
            ->paginate(25);

        return view('admin.attendance.appeals', compact('appeals'));
    }

    public function store(Request $request, Attendance $attendance)
    {
        $employee = Auth::user()->employee;
        abort_unless($employee && $attendance->employee_id === $employee->employee_id, 404);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:3000'],
        ]);

        DB::transaction(function () use ($attendance, $employee, $validated) {
            $lockedAttendance = Attendance::whereKey($attendance->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedAttendance->appeals()->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages([
                    'reason' => 'You already have a pending appeal for this attendance record.',
                ]);
            }

            AttendanceAppeal::create([
                'attendance_id' => $lockedAttendance->attendance_id,
                'employee_id' => $employee->employee_id,
                'submitted_by' => Auth::id(),
                'reason' => $validated['reason'],
                'status' => 'pending',
                'original_time_in' => $lockedAttendance->time_in,
                'original_time_out' => $lockedAttendance->time_out,
            ]);
        });

        return back()->with('success', 'Your attendance appeal was submitted to HR.');
    }

    public function storeForTeamMember(Request $request, Attendance $attendance)
    {
        $manager = Auth::user()->employee;
        abort_unless($manager, 403, 'This manager account is not linked to an employee record.');

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:3000'],
            'employee_authorized' => ['required', 'accepted'],
        ]);

        DB::transaction(function () use ($attendance, $manager, $validated) {
            $lockedAttendance = Attendance::whereKey($attendance->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $isAssignedEmployee = \App\Models\Employee::whereKey($lockedAttendance->employee_id)
                ->where('manager_employee_id', $manager->employee_id)
                ->exists();
            abort_unless($isAssignedEmployee, 404);

            if ($lockedAttendance->appeals()->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages([
                    'reason' => 'A pending appeal already exists for this attendance record.',
                ]);
            }

            AttendanceAppeal::create([
                'attendance_id' => $lockedAttendance->attendance_id,
                'employee_id' => $lockedAttendance->employee_id,
                'submitted_by' => Auth::id(),
                'employee_authorized_at' => now(),
                'reason' => $validated['reason'],
                'status' => 'pending',
                'original_time_in' => $lockedAttendance->time_in,
                'original_time_out' => $lockedAttendance->time_out,
            ]);
        });

        return back()->with('success', 'The employee’s attendance appeal was submitted to HR.');
    }

    public function review(Request $request, AttendanceAppeal $appeal, AttendanceMetrics $metrics)
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'resolution_notes' => ['required', 'string', 'max:3000'],
            'corrected_time_in' => ['nullable', 'date_format:H:i'],
            'corrected_time_out' => ['nullable', 'date_format:H:i'],
        ]);

        if ($validated['decision'] === 'approved'
            && empty($validated['corrected_time_in'])
            && empty($validated['corrected_time_out'])) {
            throw ValidationException::withMessages([
                'corrected_time_in' => 'Enter at least one corrected time before approving this appeal.',
            ]);
        }

        DB::transaction(function () use ($appeal, $validated, $metrics) {
            $lockedAppeal = AttendanceAppeal::whereKey($appeal->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedAppeal->status !== 'pending') {
                throw ValidationException::withMessages([
                    'decision' => 'This appeal has already been reviewed.',
                ]);
            }

            $timeIn = $validated['corrected_time_in'] ?? null;
            $timeOut = $validated['corrected_time_out'] ?? null;

            if ($validated['decision'] === 'approved') {
                $attendance = Attendance::whereKey($lockedAppeal->attendance_id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $corrections = $metrics->calculate(
                    $attendance->date,
                    $timeIn,
                    $timeOut
                );
                $attendance->update($corrections);

                $lockedAppeal->corrected_time_in = $corrections['time_in'];
                $lockedAppeal->corrected_time_out = $corrections['time_out'];
            }

            $lockedAppeal->status = $validated['decision'];
            $lockedAppeal->reviewed_by = Auth::id();
            $lockedAppeal->reviewed_at = now();
            $lockedAppeal->resolution_notes = $validated['resolution_notes'];
            $lockedAppeal->save();
        });

        return back()->with('success', 'Attendance appeal reviewed successfully.');
    }
}
