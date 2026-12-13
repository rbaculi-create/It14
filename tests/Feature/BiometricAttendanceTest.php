<?php

use App\Models\Attendance;
use App\Models\AttendanceAppeal;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

function createBiometricEmployee(string $employeeNumber): array
{
    $user = User::factory()->create(['role' => 'employee']);
    $employee = Employee::create([
        'user_id' => $user->id,
        'created_by' => $user->id,
        'employee_number' => $employeeNumber,
        'first_name' => 'Test',
        'last_name' => 'Employee',
    ]);

    return [$user, $employee];
}

test('HR can import CSV and Excel attendance using employee numbers', function () {
    $hr = User::factory()->create(['role' => 'hr_admin']);
    createBiometricEmployee('BIO-001');
    createBiometricEmployee('BIO-002');

    $csvTemplate = $this->actingAs($hr)
        ->get(route('attendance.template', ['format' => 'csv']))
        ->assertOk()
        ->streamedContent();
    expect($csvTemplate)->toContain('"employee_number"')->toContain('"time_out"');

    $xlsxTemplate = $this->actingAs($hr)
        ->get(route('attendance.template', ['format' => 'xlsx']))
        ->assertOk()
        ->streamedContent();
    expect(substr($xlsxTemplate, 0, 2))->toBe('PK');

    $csv = UploadedFile::fake()->createWithContent(
        'attendance.csv',
        "employee_number,date,time_in,time_out\nBIO-001,2026-12-01,08:15,17:00\n"
    );

    $this->actingAs($hr)
        ->post(route('attendance.import'), ['file' => $csv])
        ->assertRedirect(route('attendance.index'))
        ->assertSessionHasNoErrors();

    $xlsxPath = tempnam(sys_get_temp_dir(), 'biometric-attendance-');
    $workbook = new Spreadsheet;
    $workbook->getActiveSheet()->fromArray([
        ['employee_number', 'date', 'time_in', 'time_out'],
        ['BIO-002', '2026-12-02', '08:00', '16:30'],
    ], null, 'A1');
    (new Xlsx($workbook))->save($xlsxPath);
    $workbook->disconnectWorksheets();

    try {
        $xlsx = new UploadedFile(
            $xlsxPath,
            'attendance.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $this->actingAs($hr)
            ->post(route('attendance.import'), ['file' => $xlsx])
            ->assertRedirect(route('attendance.index'))
            ->assertSessionHasNoErrors();
    } finally {
        @unlink($xlsxPath);
    }

    $this->assertDatabaseHas('attendance', [
        'date' => '2026-12-01',
        'time_in' => '08:15:00',
        'time_out' => '17:00:00',
        'late_minutes' => 15,
        'overtime_hours' => 1,
    ]);
    $this->assertDatabaseHas('attendance', [
        'date' => '2026-12-02',
        'time_in' => '08:00:00',
        'time_out' => '16:30:00',
        'overtime_hours' => 0.5,
    ]);
});

test('employees can appeal their own attendance and HR approval corrects the record', function () {
    [$employeeUser, $employee] = createBiometricEmployee('BIO-003');
    $hr = User::factory()->create(['role' => 'hr_admin']);
    $attendance = Attendance::create([
        'employee_id' => $employee->employee_id,
        'date' => '2026-12-03',
        'time_in' => '08:20:00',
        'time_out' => '16:00:00',
        'overtime_hours' => 0,
        'total_hours' => 7.67,
        'status' => 'Present',
        'late_minutes' => 20,
        'undertime_minutes' => 0,
    ]);

    $this->actingAs($employeeUser)
        ->get(route('user.attendance'))
        ->assertOk()
        ->assertSee('08:20:00')
        ->assertSee('Submit appeal');

    $this->actingAs($employeeUser)
        ->post(route('user.attendance.appeals.store', $attendance), [
            'reason' => 'The biometric reader recorded the wrong clock-in time.',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $appeal = AttendanceAppeal::firstOrFail();
    $this->actingAs($hr)
        ->get(route('attendance.appeals.index'))
        ->assertOk()
        ->assertSee('The biometric reader recorded the wrong clock-in time.');

    $this->actingAs($hr)
        ->patch(route('attendance.appeals.review', $appeal), [
            'decision' => 'approved',
            'resolution_notes' => 'Verified against the device log.',
            'corrected_time_in' => '08:05',
            'corrected_time_out' => '16:00',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('attendance', [
        'attendance_id' => $attendance->attendance_id,
        'time_in' => '08:05:00',
        'late_minutes' => 5,
    ]);
    $this->assertDatabaseHas('attendance_appeals', [
        'appeal_id' => $appeal->appeal_id,
        'status' => 'approved',
        'corrected_time_in' => '08:05:00',
        'reviewed_by' => $hr->id,
    ]);
});

test('employees cannot appeal another employee attendance and cannot manually clock in', function () {
    [$employeeUser] = createBiometricEmployee('BIO-004');
    [, $otherEmployee] = createBiometricEmployee('BIO-005');
    $attendance = Attendance::create([
        'employee_id' => $otherEmployee->employee_id,
        'date' => '2026-12-04',
        'time_in' => '08:00:00',
        'time_out' => null,
        'overtime_hours' => 0,
        'total_hours' => 0,
        'status' => 'Present',
        'late_minutes' => 0,
        'undertime_minutes' => 0,
    ]);

    $this->actingAs($employeeUser)
        ->post(route('user.attendance.appeals.store', $attendance), ['reason' => 'Not my record'])
        ->assertNotFound();

    $this->actingAs($employeeUser)
        ->post('/my-attendance/clock-in')
        ->assertNotFound();

    $this->actingAs($employeeUser)
        ->post('/my-attendance/clock-out')
        ->assertNotFound();

    $this->actingAs($employeeUser)
        ->get(route('user.dashboard'))
        ->assertOk()
        ->assertDontSee('Clock In')
        ->assertDontSee('Clock Out');
});

test('biometric import records weekend day offs without counting them absent and preserves weekday absences', function () {
    $hr = User::factory()->create(['role' => 'hr_admin']);
    [, $employee] = createBiometricEmployee('BIO-DAYOFF');
    $file = UploadedFile::fake()->createWithContent(
        'attendance.csv',
        "employee_number,date,time_in,time_out\nBIO-DAYOFF,2026-12-05,DAYOFF,DAYOFF\nBIO-DAYOFF,2026-12-07,,\n"
    );

    $this->actingAs($hr)
        ->post(route('attendance.import'), ['file' => $file])
        ->assertRedirect(route('attendance.index'))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('attendance', [
        'employee_id' => $employee->employee_id,
        'date' => '2026-12-05',
        'status' => 'Day Off',
        'time_in' => null,
        'time_out' => null,
        'late_minutes' => 0,
        'undertime_minutes' => 0,
    ]);
    $this->assertDatabaseHas('attendance', [
        'employee_id' => $employee->employee_id,
        'date' => '2026-12-07',
        'status' => 'Absent',
        'time_in' => null,
        'time_out' => null,
    ]);
});

test('biometric import rejects DAYOFF markers on weekdays', function () {
    $hr = User::factory()->create(['role' => 'hr_admin']);
    createBiometricEmployee('BIO-WEEKDAY-OFF');
    $file = UploadedFile::fake()->createWithContent(
        'attendance.csv',
        "employee_number,date,time_in,time_out\nBIO-WEEKDAY-OFF,2026-12-07,DAYOFF,DAYOFF\n"
    );

    $this->actingAs($hr)
        ->post(route('attendance.import'), ['file' => $file])
        ->assertSessionHasErrors('file');

    $this->assertDatabaseCount('attendance', 0);
});

test('manager can view assigned attendance and submit an employee-authorized appeal only for direct reports', function () {
    [$managerUser, $manager] = createBiometricEmployee('BIO-MANAGER');
    $managerUser->update(['role' => 'manager']);
    [, $directReport] = createBiometricEmployee('BIO-REPORT');
    $directReport->update(['first_name' => 'Assigned', 'last_name' => 'Report']);
    $directReport->update(['manager_employee_id' => $manager->employee_id]);
    [, $unassignedEmployee] = createBiometricEmployee('BIO-UNASSIGNED');
    $unassignedEmployee->update(['first_name' => 'Outside', 'last_name' => 'Employee']);

    $reportAttendance = Attendance::create([
        'employee_id' => $directReport->employee_id,
        'date' => '2026-12-06',
        'time_in' => '08:20:00',
        'time_out' => '16:00:00',
        'overtime_hours' => 0,
        'total_hours' => 7.67,
        'status' => 'Present',
        'late_minutes' => 20,
        'undertime_minutes' => 0,
    ]);
    $unassignedAttendance = Attendance::create([
        'employee_id' => $unassignedEmployee->employee_id,
        'date' => '2026-12-06',
        'time_in' => '08:00:00',
        'time_out' => '16:00:00',
        'overtime_hours' => 0,
        'total_hours' => 8,
        'status' => 'Present',
        'late_minutes' => 0,
        'undertime_minutes' => 0,
    ]);

    $managerUser->password = 'manager-test-password';
    $managerUser->save();
    $this->post('/login', [
        'email' => $managerUser->email,
        'password' => 'manager-test-password',
    ])->assertRedirect(route('manager.attendance.index'));

    $this->actingAs($managerUser)
        ->get(route('manager.attendance.index'))
        ->assertOk()
        ->assertSee($directReport->name)
        ->assertDontSee($unassignedEmployee->name);

    $this->actingAs($managerUser)
        ->post(route('manager.attendance.appeals.store', $reportAttendance), [
            'reason' => 'The employee reported that the recorded clock-in is incorrect.',
        ])
        ->assertSessionHasErrors('employee_authorized');
    $this->assertDatabaseCount('attendance_appeals', 0);

    $this->actingAs($managerUser)
        ->post(route('manager.attendance.appeals.store', $reportAttendance), [
            'reason' => 'The employee reported that the recorded clock-in is incorrect.',
            'employee_authorized' => '1',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('attendance_appeals', [
        'attendance_id' => $reportAttendance->attendance_id,
        'employee_id' => $directReport->employee_id,
        'submitted_by' => $managerUser->id,
        'status' => 'pending',
    ]);
    expect(AttendanceAppeal::firstOrFail()->employee_authorized_at)->not->toBeNull();

    $this->actingAs($managerUser)
        ->post(route('manager.attendance.appeals.store', $unassignedAttendance), [
            'reason' => 'Attempt outside assigned team.',
            'employee_authorized' => '1',
        ])
        ->assertNotFound();

    $employeeUser = User::factory()->create(['role' => 'employee']);
    $this->actingAs($employeeUser)
        ->get(route('manager.attendance.index'))
        ->assertForbidden();
});

test('biometric reimports update existing records but preserve records with appeals', function () {
    $hr = User::factory()->create(['role' => 'hr_admin']);
    [, $employee] = createBiometricEmployee('BIO-006');

    $upload = function (string $timeIn) {
        return UploadedFile::fake()->createWithContent(
            'attendance.csv',
            "employee_number,date,time_in,time_out\nBIO-006,2026-12-05,{$timeIn},16:00\n"
        );
    };

    $this->actingAs($hr)
        ->post(route('attendance.import'), ['file' => $upload('08:00')])
        ->assertSessionHasNoErrors();
    $this->actingAs($hr)
        ->post(route('attendance.import'), ['file' => $upload('08:10')])
        ->assertSessionHasNoErrors();

    $attendance = Attendance::firstOrFail();
    expect(Attendance::count())->toBe(1);
    expect($attendance->time_in)->toBe('08:10:00');

    AttendanceAppeal::create([
        'attendance_id' => $attendance->attendance_id,
        'employee_id' => $employee->employee_id,
        'reason' => 'Pending verification.',
        'status' => 'pending',
        'original_time_in' => $attendance->time_in,
        'original_time_out' => $attendance->time_out,
    ]);

    $this->actingAs($hr)
        ->post(route('attendance.import'), ['file' => $upload('08:30')])
        ->assertSessionHasErrors('file');

    expect($attendance->fresh()->time_in)->toBe('08:10:00');
    expect(Attendance::count())->toBe(1);
});
