<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use Illuminate\Support\Facades\Auth;

class ManagerAttendanceController extends Controller
{
    public function index()
    {
        $manager = Auth::user()->employee;
        abort_unless($manager, 403, 'This manager account is not linked to an employee record.');

        $attendances = Attendance::with(['employee', 'appeals.submitter'])
            ->whereHas('employee', fn ($query) => $query->where('manager_employee_id', $manager->employee_id))
            ->latest('date')
            ->paginate(25);

        return view('manager.attendance.index', compact('attendances'));
    }
}
