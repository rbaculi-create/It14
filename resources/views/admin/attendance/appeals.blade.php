@extends('layouts.master')

@section('title', 'Attendance Appeals')

@section('content')
<div class="govt-container">
    <div class="content-header">
        <div>
            <h2 class="header-title">Attendance Appeals</h2>
            <p class="header-subtitle">Review employee disputes and correct approved attendance records.</p>
        </div>
        <a class="btn-primary" href="{{ route('attendance.index') }}">Back to Attendance</a>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-error">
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
                    <th>Imported Times</th>
                    <th>Employee Appeal</th>
                    <th>Status / Resolution</th>
                    <th>HR Review</th>
                </tr>
            </thead>
            <tbody>
                @forelse($appeals as $appeal)
                    <tr>
                        <td>
                            <strong>{{ $appeal->employee?->name ?? 'Employee record unavailable' }}</strong><br>
                            {{ $appeal->employee?->employee_number ?? '' }}<br>
                            {{ $appeal->attendance?->date ? \Carbon\Carbon::parse($appeal->attendance->date)->format('M d, Y') : 'Attendance removed' }}
                        </td>
                        <td>
                            In: {{ $appeal->original_time_in ?? '—' }}<br>
                            Out: {{ $appeal->original_time_out ?? '—' }}
                        </td>
                        <td style="white-space: pre-wrap;">
                            @if($appeal->submitter)
                                <div>Filed by {{ $appeal->submitter->name }}</div>
                            @endif
                            @if($appeal->employee_authorized_at)
                                <div>Employee authorization confirmed {{ $appeal->employee_authorized_at->format('M d, Y g:i A') }}</div>
                            @endif
                            {{ $appeal->reason }}
                        </td>
                        <td>
                            <strong>{{ ucfirst($appeal->status) }}</strong>
                            @if($appeal->resolution_notes)
                                <div style="white-space: pre-wrap; margin-top: 0.5rem;">{{ $appeal->resolution_notes }}</div>
                            @endif
                            @if($appeal->corrected_time_in || $appeal->corrected_time_out)
                                <div style="margin-top: 0.5rem;">
                                    Corrected In: {{ $appeal->corrected_time_in ?? '—' }}<br>
                                    Corrected Out: {{ $appeal->corrected_time_out ?? '—' }}
                                </div>
                            @endif
                        </td>
                        <td>
                            @if($appeal->status === 'pending')
                                <form action="{{ route('attendance.appeals.review', $appeal) }}" method="POST" onsubmit="return confirm('Are you sure to proceed?')">
                                    @csrf
                                    @method('PATCH')
                                    <label>
                                        Decision
                                        <select name="decision" required>
                                            <option value="approved">Approve and correct record</option>
                                            <option value="rejected">Reject appeal</option>
                                        </select>
                                    </label>
                                    <label>
                                        Corrected clock-in
                                        <input type="time" name="corrected_time_in"
                                            value="{{ $appeal->attendance?->time_in ? substr($appeal->attendance->time_in, 0, 5) : '' }}">
                                    </label>
                                    <label>
                                        Corrected clock-out
                                        <input type="time" name="corrected_time_out"
                                            value="{{ $appeal->attendance?->time_out ? substr($appeal->attendance->time_out, 0, 5) : '' }}">
                                    </label>
                                    <label>
                                        HR response
                                        <textarea name="resolution_notes" rows="3" maxlength="3000" required></textarea>
                                    </label>
                                    <button type="submit" class="btn-primary">Save HR decision</button>
                                </form>
                            @else
                                <div>{{ $appeal->reviewer?->name ?? 'HR' }}</div>
                                <div>{{ $appeal->reviewed_at?->format('M d, Y g:i A') }}</div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="empty-state">No attendance appeals have been submitted.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $appeals->links() }}
</div>
@endsection
