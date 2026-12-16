@extends('layouts.master')

@section('title', 'Attendance Management')

@section('styles')
<link rel="stylesheet" href="{{ asset('css/common/modals.css') }}">
<link rel="stylesheet" href="{{ asset('css/common/tables.css') }}">
<link rel="stylesheet" href="{{ asset('css/admin/department.css') }}">
@endsection

@section('content')

<div class="govt-container">

    {{-- HEADER --}}
    <div class="content-header">
        <div>
            <h2 class="header-title">Attendance Management</h2>
            <p class="header-subtitle">
                Manage employee attendance records
            </p>
        </div>

        <button class="btn-primary" onclick="openModal()">
            <i data-lucide="plus"></i>
            Add Attendance
        </button>
        <a class="btn-primary" href="{{ route('attendance.appeals.index') }}">
            <i data-lucide="message-square-warning"></i>
            Review Appeals
        </a>
    </div>

    <div class="department-table-container" style="padding: 1.25rem; margin-bottom: 1.5rem;">
        <h3 style="margin: 0 0 0.5rem;">Import Biometric Attendance</h3>
        <p style="margin: 0 0 1rem;">
            Upload one CSV or Excel file with rows for all employees; each row is matched by employee number. Existing records for the same employee and date are updated.
            Rows with an attendance appeal cannot be overwritten by an import.
        </p>
        <div style="display: flex; gap: 1rem; flex-wrap: wrap; margin-bottom: 1rem;">
            <a href="{{ route('attendance.template', ['format' => 'csv']) }}">Download CSV template</a>
            <a href="{{ route('attendance.template', ['format' => 'xlsx']) }}">Download Excel template</a>
        </div>
        <form action="{{ route('attendance.import') }}" method="POST" enctype="multipart/form-data" onsubmit="return confirm('Are you sure to proceed?')">
            @csrf
            <label for="biometric-file">Biometric export (.csv or .xlsx)</label>
            <input id="biometric-file" type="file" name="file" accept=".csv,.xlsx" required>
            <button type="submit" class="btn-primary" style="margin-left: 0.5rem;">Upload and import</button>
            <p style="margin: 0.75rem 0 0; font-size: 0.875rem;">
                Required columns: <code>employee_number</code>, <code>date</code>, <code>time_in</code>, <code>time_out</code>.
                Use YYYY-MM-DD dates and HH:MM or HH:MM:SS times. Weekday rows with both punches blank become Absent; one missing punch remains Present if the other exists. Mark both times DAYOFF on weekends to record Day Off without an absence deduction.
                Maximum 5,000 rows and 10 MB per file.
            </p>
        </form>
    </div>

    {{-- SUCCESS MESSAGE --}}
    @if(session('success'))
        <div class="alert alert-success">
            <i data-lucide="check-circle"></i>
            {{ session('success') }}
        </div>
    @endif

    {{-- ERROR MESSAGE --}}
    @if($errors->any())
        <div class="alert alert-error">
            <i data-lucide="alert-circle"></i>

            <ul>
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- TABLE --}}
    <div class="department-table-container">

        <table class="department-table">

            <thead>
                <tr>
                    <th>#</th>
                    <th>Employee</th>
                    <th>Date</th>
                    <th>Time In</th>
                    <th>Time Out</th>
                    <th>Total Hours</th>
                    <th>Overtime</th>
                    <th>Status</th>
                    <th>Late</th>
                    <th>Undertime</th>
                </tr>
            </thead>

            <tbody>

                @forelse($attendance as $index => $row)

                    <tr>

                        <td>{{ $index + 1 }}</td>

                        <td>
                            {{ $row->employee->first_name ?? '' }}
                            {{ $row->employee->last_name ?? '' }}
                        </td>

                        <td>
                            {{ \Carbon\Carbon::parse($row->date)->format('M d, Y') }}
                        </td>

                        <td>
                            {{ $row->time_in ?? '-' }}
                        </td>

                        <td>
                            {{ $row->time_out ?? '-' }}
                        </td>

                        <td>
                            {{ number_format($row->total_hours, 2) }}
                        </td>

                        <td>
                            {{ number_format($row->overtime_hours, 2) }}
                        </td>

                        <td>
                            <span class="badge-pg">
                                {{ $row->status }}
                            </span>
                        </td>

                        <td>
                            {{ $row->late_minutes }} mins
                        </td>

                        <td>
                            {{ $row->undertime_minutes }} mins
                        </td>

                    </tr>

                @empty

                    <tr>
                        <td colspan="10" class="empty-state">
                            No attendance records found.
                        </td>
                    </tr>

                @endforelse

            </tbody>

        </table>

    </div>

</div>

{{-- ADD MODAL --}}
<div id="attendanceModal" class="modal-backdrop">

    <div class="modal-content">

        <div class="modal-header">

            <h3 class="modal-title">
                Add Attendance
            </h3>

            <button class="btn-close" onclick="closeModal()">
                <i data-lucide="x"></i>
            </button>

        </div>

        <form class="modal-form"
              action="{{ route('attendance.store') }}"
              method="POST"
              onsubmit="return confirm('Are you sure to proceed?')">

            @csrf

            {{-- EMPLOYEE --}}
            <div class="form-group-full">

                <label>
                    Employee
                    <span class="required">*</span>
                </label>

                <select name="employee_id"
                        class="form-input"
                        required>

                    <option value="">
                        Select Employee
                    </option>

                    @foreach($employees as $employee)

                        <option value="{{ $employee->employee_id }}">

                            {{ $employee->first_name }}
                            {{ $employee->last_name }}

                        </option>

                    @endforeach

                </select>

            </div>

            {{-- DATE --}}
            <div class="form-row">

                <div class="form-group">

                    <label>
                        Date
                        <span class="required">*</span>
                    </label>

                    <input type="date"
                           name="date"
                           class="form-input"
                           required>

                </div>

                <div class="form-group">

                    <label>
                        Status
                        <span class="required">*</span>
                    </label>

                    <select name="status"
                            class="form-input"
                            required>

                        <option value="Present">
                            Present
                        </option>

                        <option value="Absent">
                            Absent
                        </option>

                        <option value="Leave">
                            Leave
                        </option>

                    </select>

                </div>

            </div>

            {{-- TIME --}}
            <div class="form-row">

                <div class="form-group">

                    <label>Time In</label>

                    <input type="time"
                           name="time_in"
                           class="form-input">

                </div>

                <div class="form-group">

                    <label>Time Out</label>

                    <input type="time"
                           name="time_out"
                           class="form-input">

                </div>

            </div>

            {{-- HOURS --}}
            <div class="form-row">

                <div class="form-group">

                    <label>Total Hours</label>

                    <input type="number"
                           step="0.01"
                           name="total_hours"
                           class="form-input"
                           value="0">

                </div>

                <div class="form-group">

                    <label>Overtime Hours</label>

                    <input type="number"
                           step="0.01"
                           name="overtime_hours"
                           class="form-input"
                           value="0">

                </div>

            </div>

            {{-- DEDUCTIONS --}}
            <div class="form-row">

                <div class="form-group">

                    <label>Late Minutes</label>

                    <input type="number"
                           name="late_minutes"
                           class="form-input"
                           value="0">

                </div>

                <div class="form-group">

                    <label>Undertime Minutes</label>

                    <input type="number"
                           name="undertime_minutes"
                           class="form-input"
                           value="0">

                </div>

            </div>

            {{-- FOOTER --}}
            <div class="modal-footer">

                <button type="button"
                        class="btn-secondary"
                        onclick="closeModal()">

                    Cancel

                </button>

                <button type="submit"
                        class="btn-primary">

                    Save Attendance

                </button>

            </div>

        </form>

    </div>

</div>

@endsection

@section('scripts')

<script>

    function openModal() {
        document
            .getElementById('attendanceModal')
            .classList
            .add('show');

        lucide.createIcons();
    }

    function closeModal() {
        document
            .getElementById('attendanceModal')
            .classList
            .remove('show');
    }

    window.onclick = function(e) {

        if (e.target ==
            document.getElementById('attendanceModal')) {

            closeModal();
        }
    };

    @if($errors->any())

        document.addEventListener(
            'DOMContentLoaded',
            () => openModal()
        );

    @endif

</script>

@endsection