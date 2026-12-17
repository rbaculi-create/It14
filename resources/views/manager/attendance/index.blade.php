@extends('layouts.master')

@section('title', 'Team Attendance')

@section('content')
<div class="govt-container">
    <div class="content-header">
        <div>
            <h2 class="header-title">Team Attendance</h2>
            <p class="header-subtitle">Review your assigned employees’ biometric records and raise an appeal when an employee requests it.</p>
        </div>
    </div>

    @if(session('success'))
        <div role="status" class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div role="alert" class="alert alert-error">
            <ul>
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="department-table-container">
        <table class="department-table">
            <thead>
                <tr>
                    <th>Employee / Date</th>
                    <th>Attendance</th>
                    <th>Appeal / HR response</th>
                </tr>
            </thead>
            <tbody>
                @forelse($attendances as $attendance)
                    @php($latestAppeal = $attendance->appeals->sortByDesc('created_at')->first())
                    <tr>
                        <td>
                            <strong>{{ $attendance->employee?->name ?? 'Employee record unavailable' }}</strong><br>
                            {{ $attendance->employee?->employee_number }}<br>
                            {{ \Carbon\Carbon::parse($attendance->date)->format('M d, Y') }}
                        </td>
                        <td>
                            {{ $attendance->status }}<br>
                            In: {{ $attendance->time_in ?? '—' }}<br>
                            Out: {{ $attendance->time_out ?? '—' }}<br>
                            Late: {{ $attendance->late_minutes ?? 0 }} min
                        </td>
                        <td>
                            @if($latestAppeal)
                                <strong>{{ ucfirst($latestAppeal->status) }}</strong>
                                @if($latestAppeal->submitted_by && $latestAppeal->submitter)
                                    <div>Filed by {{ $latestAppeal->submitter->name }}</div>
                                @endif
                                @if($latestAppeal->employee_authorized_at)
                                    <div>Employee authorization confirmed {{ $latestAppeal->employee_authorized_at->format('M d, Y g:i A') }}</div>
                                @endif
                                <div style="white-space: pre-wrap;">{{ $latestAppeal->reason }}</div>
                                @if($latestAppeal->resolution_notes)
                                    <div>HR response: {{ $latestAppeal->resolution_notes }}</div>
                                @endif
                            @else
                                <strong>No appeal submitted</strong>
                            @endif

                            @if(!$latestAppeal || $latestAppeal->status !== 'pending')
                                <form action="{{ route('manager.attendance.appeals.store', $attendance) }}" method="POST" style="margin-top: 0.75rem;" onsubmit="return confirm('Are you sure to proceed?')">
                                    @csrf
                                    <label for="reason-{{ $attendance->attendance_id }}">Discrepancy reported by employee</label>
                                    <textarea id="reason-{{ $attendance->attendance_id }}" name="reason" rows="3" maxlength="3000" required></textarea>
                                    <label>
                                        <input type="checkbox" name="employee_authorized" value="1" required>
                                        The employee asked me to submit this appeal.
                                    </label>
                                    <button type="submit" class="btn-primary">Submit appeal to HR</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="empty-state">No attendance records were found for your assigned employees.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $attendances->links() }}
</div>
@endsection
