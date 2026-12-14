<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\PositionController;
use App\Http\Controllers\LeaveRequestController;
use App\Http\Controllers\LeaveController;
use App\Http\Controllers\SssController;
use App\Http\Controllers\PhilhealthController;
use App\Http\Controllers\PagibigController;
use App\Http\Controllers\TaxController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\AllowanceClaimController;
use App\Http\Controllers\EmployeeLoanController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendanceAppealController;
use App\Http\Controllers\BiometricAttendanceController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\PasswordResetController;

Route::get('/', function () {
    return redirect()->route('login');
});

Route::get('/login', function () {
    return view('auth.login');
})->name('login');

Route::get('/password-reset', [PasswordResetController::class, 'showRequestForm'])->name('password.request');

Route::post('/password-email', [PasswordResetController::class, 'sendResetLink'])->name('password.email');
Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
Route::post('/reset-password', [PasswordResetController::class, 'reset'])->name('password.update');

Route::post('/login', function (Illuminate\Http\Request $request) {
    $credentials = $request->validate([
        'email' => ['required', 'email'],
        'password' => ['required'],
    ]);

    $email = $credentials['email'];
    $throttleKey = \Illuminate\Support\Str::transliterate(
        \Illuminate\Support\Str::lower($email) . '|' . $request->ip()
    );
    $browser = \App\Models\LoginLog::parseBrowser($request->userAgent());

    if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($throttleKey, 5)) {
        \App\Models\LoginLog::create([
            'email' => $email,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'browser' => $browser,
            'status' => 'LOCKED',
            'locked_until' => now()->addSeconds(
                \Illuminate\Support\Facades\RateLimiter::availableIn($throttleKey)
            ),
        ]);

        return back()->withErrors([
            'email' => 'Too many login attempts. Please try again later.',
        ])->onlyInput('email');
    }

    $superadmin = \App\Models\Superadmin::where('username', $email)->first();
    if ($superadmin && \Illuminate\Support\Facades\Hash::check($credentials['password'], $superadmin->password)) {
        \Illuminate\Support\Facades\RateLimiter::clear($throttleKey);
        $request->session()->put('superadmin_id', $superadmin->superadmin_id);
        $request->session()->put('superadmin_username', $superadmin->username);
        $request->session()->regenerate();

        \App\Models\LoginLog::create([
            'email' => $email,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'browser' => $browser,
            'status' => 'SUCCESS',
        ]);
        \App\Services\AuditLogger::log('Logged In', 'Superadmin authenticated successfully.');

        return redirect()->route('superadmin.dashboard');
    }

    $remember = $request->boolean('remember');

    if (Illuminate\Support\Facades\Auth::attempt($credentials, $remember)) {
        $user = Illuminate\Support\Facades\Auth::user();
        if ($user->is_suspended) {
            Illuminate\Support\Facades\Auth::logout();
            \Illuminate\Support\Facades\RateLimiter::hit($throttleKey, 900);
            \App\Models\LoginLog::create([
                'user_id' => $user->id,
                'email' => $email,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'browser' => $browser,
                'status' => 'SUSPENDED',
            ]);

            return back()->withErrors([
                'email' => 'Your account has been suspended. Please contact an administrator.',
            ])->onlyInput('email');
        }

        \Illuminate\Support\Facades\RateLimiter::clear($throttleKey);
        $request->session()->regenerate();

        \App\Models\LoginLog::create([
            'user_id' => $user->id,
            'email' => $email,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'browser' => $browser,
            'status' => 'SUCCESS',
        ]);
        \App\Services\AuditLogger::log('Logged In', 'User authenticated successfully.');

        $route = match ($user->role) {
            'admin', 'hr_admin' => 'dashboard',
            'it_admin' => 'it_admin.dashboard',
            'finance_admin' => 'finance_admin.dashboard',
            'manager' => 'manager.attendance.index',
            default => 'user.dashboard',
        };

        return redirect()->intended(route($route));
    }

    \Illuminate\Support\Facades\RateLimiter::hit($throttleKey, 900);
    $status = \Illuminate\Support\Facades\RateLimiter::tooManyAttempts($throttleKey, 5)
        ? 'LOCKED'
        : 'FAILED';
    \App\Models\LoginLog::create([
        'email' => $email,
        'ip_address' => $request->ip(),
        'user_agent' => $request->userAgent(),
        'browser' => $browser,
        'status' => $status,
        'locked_until' => $status === 'LOCKED'
            ? now()->addSeconds(\Illuminate\Support\Facades\RateLimiter::availableIn($throttleKey))
            : null,
    ]);

    return back()->withErrors([
        'email' => 'The provided credentials do not match our records.',
    ])->onlyInput('email');
});
Route::middleware(['auth', 'manager'])->prefix('manager')->name('manager.')->group(function () {
    Route::get('/attendance', [App\Http\Controllers\ManagerAttendanceController::class, 'index'])
        ->name('attendance.index');
    Route::post('/attendance/{attendance}/appeals', [AttendanceAppealController::class, 'storeForTeamMember'])
        ->name('attendance.appeals.store');
});
Route::middleware(['auth', 'employee'])->group(function () {
    // EMPLOYEE ROUTES (Strictly for Employees only)
    Route::get('/user-dashboard', [DashboardController::class, 'userIndex'])->name('user.dashboard');

    Route::get('/my-attendance', [AttendanceController::class, 'myAttendance'])->name('user.attendance');
    Route::get('/my-attendance/report', [AttendanceController::class, 'report'])->name('user.attendance.report');
    Route::post('/my-attendance/{attendance}/appeals', [AttendanceAppealController::class, 'store'])
        ->name('user.attendance.appeals.store');

    Route::get('/payslip', [PayrollController::class, 'myPayslip'])->name('user.payslip');
    Route::get('/payslip/{payroll}/download-pdf', [PayrollController::class, 'downloadPayslipPdf'])->name('user.payslip.download_pdf');

    Route::get('/leave_form', [LeaveController::class, 'showForm'])->name('user.leave_form');
    Route::post('/leave_form', [LeaveController::class, 'store'])->name('user.leave_form.store');
    Route::get('/my-requests', [LeaveRequestController::class, 'myRequests'])->name('user.my_requests');
    Route::get('/allowance-claims', [AllowanceClaimController::class, 'employeeIndex'])->name('user.allowance_claims.index');
    Route::post('/allowance-claims', [AllowanceClaimController::class, 'store'])->name('user.allowance_claims.store');
    Route::get('/loan-requests', [EmployeeLoanController::class, 'employeeIndex'])->name('user.loans.index');
    Route::post('/loan-requests', [EmployeeLoanController::class, 'store'])->name('user.loans.store');

    Route::get('/my-attendance/day-status', [AttendanceController::class, 'getDayStatus'])->name('user.day_status');

});

// SHARED ROUTES (Accessible by both Employees and Admins)
Route::middleware(['auth'])->group(function () {
    Route::get('/allowance-claims/{claim}/receipt', [AllowanceClaimController::class, 'receipt'])
        ->name('allowance_claims.receipt');

    Route::get('/profile/settings', function () {
        if (in_array(Illuminate\Support\Facades\Auth::user()->role, ['admin', 'hr_admin'], true)) {
            return view('admin.settings.index');
        }
        return view('user.settings.index');
    })->name('profile.settings');
    Route::put('/profile/settings', [App\Http\Controllers\ProfileController::class, 'update'])
        ->name('profile.update');
    Route::put('/profile/password', [App\Http\Controllers\ProfileController::class, 'updatePassword'])
        ->name('profile.password.update');
});

Route::middleware(['auth', 'admin'])->group(function () {
    // ADMIN ROUTES (Strictly for Admins only)
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/analytics', [DashboardController::class, 'analytics'])->name('analytics.index');

    // Employees Management
    Route::get('/employees/create', [EmployeeController::class, 'create'])->name('employees.create');
    Route::post('/employees', [EmployeeController::class, 'store'])->name('employees.store');
    Route::get('/employees/archived', [EmployeeController::class, 'archived'])->name('employees.archived');
    Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index');
    Route::put('/employees/{employee}', [EmployeeController::class, 'update'])->name('employees.update');
    Route::post('/employees/{id}/restore', [EmployeeController::class, 'restore'])->name('employees.restore');
    Route::delete('/employees/{employee}', [EmployeeController::class, 'destroy'])->name('employees.destroy');

    // Departments
    Route::get('/department/index', [DepartmentController::class, 'index'])->name('department.index');
    Route::post('/department', [DepartmentController::class, 'store'])->name('department.store');
    Route::delete('/department/{department}', [DepartmentController::class, 'destroy'])->name('department.destroy');

    // Positions
    Route::get('/positions/index', [PositionController::class, 'index'])->name('position.index');
    Route::post('/positions', [PositionController::class, 'store'])->name('position.store');
    Route::delete('/positions/{position}', [PositionController::class, 'destroy'])->name('position.destroy');

    // Deductions & Contributions
    Route::get('/sss/index', [SssController::class, 'index'])->name('sss.index');
    Route::post('/sss', [SssController::class, 'store'])->name('sss.store');
    Route::put('/sss/{sss}', [SssController::class, 'update'])->name('sss.update');
    Route::delete('/sss/{sss}', [SssController::class, 'destroy'])->name('sss.destroy');

    Route::get('/philhealth/index', [PhilhealthController::class, 'index'])->name('philhealth.index');
    Route::post('/philhealth', [PhilhealthController::class, 'store'])->name('philhealth.store');
    Route::put('/philhealth/{philhealth}', [PhilhealthController::class, 'update'])->name('philhealth.update');
    Route::delete('/philhealth/{philhealth}', [PhilhealthController::class, 'destroy'])->name('philhealth.destroy');

    Route::get('/pagibig', [PagibigController::class, 'index'])->name('pagibig.index');
    Route::post('/pagibig', [PagibigController::class, 'store'])->name('pagibig.store');
    Route::put('/pagibig/{pagibig}', [PagibigController::class, 'update'])->name('pagibig.update');
    Route::delete('/pagibig/{pagibig}', [PagibigController::class, 'destroy'])->name('pagibig.destroy');

    Route::get('/tax/index', [TaxController::class, 'index'])->name('tax.index');
    Route::post('/tax', [TaxController::class, 'store'])->name('tax.store');
    Route::put('/tax/{tax}', [TaxController::class, 'update'])->name('tax.update');
    Route::delete('/tax/{tax}', [TaxController::class, 'destroy'])->name('tax.destroy');

    // Attendance Management
    Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::post('/attendance', [AttendanceController::class, 'store'])->name('attendance.store');
    Route::post('/attendance/import', [BiometricAttendanceController::class, 'import'])->name('attendance.import');
    Route::get('/attendance/template', [BiometricAttendanceController::class, 'template'])->name('attendance.template');
    Route::get('/attendance/appeals', [AttendanceAppealController::class, 'index'])->name('attendance.appeals.index');
    Route::patch('/attendance/appeals/{appeal}/review', [AttendanceAppealController::class, 'review'])->name('attendance.appeals.review');

    // Leave Approvals & Workflow
    Route::get('/approval_workflow', [LeaveRequestController::class, 'index'])->name('approval_workflow.index');
    Route::patch('/approval_workflow/{leaveRequest}/status', [LeaveRequestController::class, 'updateStatus'])->name('approval_workflow.status');
    Route::get('/allowance-claims/review', [AllowanceClaimController::class, 'hrIndex'])->name('allowance_claims.hr.index');
    Route::patch('/allowance-claims/{claim}/hr-review', [AllowanceClaimController::class, 'hrReview'])->name('allowance_claims.hr.review');
    Route::get('/loan-requests/review', [EmployeeLoanController::class, 'hrIndex'])->name('loans.hr.index');
    Route::patch('/loan-requests/{loan}/hr-review', [EmployeeLoanController::class, 'hrReview'])->name('loans.hr.review');
    Route::post('/notifications/clear', [LeaveRequestController::class, 'clearNotifications'])->name('notifications.clear');
    Route::post('/notifications/mark-as-viewed', [LeaveRequestController::class, 'markAsViewed'])->name('notifications.viewed');

    // Reports
    Route::get('/reports', [ReportsController::class, 'index'])->name('reports.index');
    Route::get('/reports/details/{type}', [ReportsController::class, 'details'])->name('reports.details');
    Route::get('/reports/export/{type}', [ReportsController::class, 'export'])->name('reports.export');

    Route::get('/security-logs/login', [App\Http\Controllers\SecurityLogController::class, 'loginLogs'])->name('admin.security_logs');
    Route::post('/security-logs/unlock', [App\Http\Controllers\SecurityLogController::class, 'unlock'])->name('security_logs.unlock');
    Route::post('/security-logs/toggle-suspend', [App\Http\Controllers\SecurityLogController::class, 'toggleSuspend'])->name('security_logs.suspend');
});

Route::prefix('superadmin')->name('superadmin.')->group(function () {
    Route::middleware('superadmin.auth')->group(function () {
        Route::get('/dashboard', [App\Http\Controllers\SuperAdminController::class, 'dashboard'])->name('dashboard');
        Route::get('/analytics', [App\Http\Controllers\SuperAdminController::class, 'analytics'])->name('analytics');
        Route::get('/security', [App\Http\Controllers\SuperAdminController::class, 'security'])->name('security');
        Route::get('/security-logs', [App\Http\Controllers\SuperAdminController::class, 'securityLogs'])->name('security_logs');
        Route::get('/Administrator', [App\Http\Controllers\SuperAdminController::class, 'Administrator'])->name('Administrator');
        Route::post('/Administrator', [App\Http\Controllers\SuperAdminController::class, 'storeAdmin'])->name('Administrator.store');
        Route::get('/AuditLogs', [App\Http\Controllers\SuperAdminController::class, 'AuditLogs'])->name('AuditLogs');
        Route::post('/security-logs/unlock', [App\Http\Controllers\SecurityLogController::class, 'unlock'])->name('security_logs.unlock');
        Route::post('/security-logs/toggle-suspend', [App\Http\Controllers\SuperAdminController::class, 'toggleSuspend'])->name('security_logs.suspend');
    });

    Route::post('/logout', [App\Http\Controllers\SuperAdminController::class, 'logout'])->name('logout');
});

Route::middleware(['auth', 'payroll_access'])->group(function () {
    Route::post('/payroll/run/{employee}/{from}/{to}', [PayrollController::class, 'runForEmployee'])->name('payroll.run');
    Route::get('/payroll/payslip-preview', [PayrollController::class, 'payslipPreview'])->name('payroll.payslip.preview');
    Route::get('/payroll', [PayrollController::class, 'index'])->name('payroll.index');
    Route::get('/payroll/{payroll}/download-pdf', [PayrollController::class, 'downloadPayslipPdf'])->name('payroll.download_pdf');
});

Route::middleware(['auth', 'it_admin'])->prefix('it_admin')->name('it_admin.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'itAdminDashboard'])->name('dashboard');
    Route::get('/security-logs/login', [App\Http\Controllers\SecurityLogController::class, 'loginLogsIT'])->name('security_logs');
    Route::post('/security-logs/unlock', [App\Http\Controllers\SecurityLogController::class, 'unlockIT'])->name('security_logs.unlock');
    Route::post('/security-logs/toggle-suspend', [App\Http\Controllers\SecurityLogController::class, 'toggleSuspendIT'])->name('security_logs.suspend');
    Route::get('/analytics', [DashboardController::class, 'analytics'])->name('analytics');
    Route::get('/audit-logs', [App\Http\Controllers\SecurityLogController::class, 'auditLogs'])->name('audit_logs');
    Route::get('/session-management', [App\Http\Controllers\SecurityLogController::class, 'sessionManagement'])->name('session_management');
    Route::delete('/session-management/{sessionId}', [App\Http\Controllers\SecurityLogController::class, 'revokeSession'])->name('session_management.revoke');
    Route::delete('/session-management', [App\Http\Controllers\SecurityLogController::class, 'revokeAllSessions'])->name('session_management.revoke_all');
    Route::get('/users', [App\Http\Controllers\UserController::class, 'index'])->name('users');
    Route::get('/users/create-edit/{user?}', [App\Http\Controllers\UserController::class, 'createEdit'])->name('users.create_edit');
    Route::post('/users', [App\Http\Controllers\UserController::class, 'store'])->name('users.store');
    Route::put('/users/{user}', [App\Http\Controllers\UserController::class, 'update'])->name('users.update');
    Route::delete('/users/{user}', [App\Http\Controllers\UserController::class, 'destroy'])->name('users.destroy');
    Route::post('/users/{user}/toggle-suspend', [App\Http\Controllers\UserController::class, 'toggleSuspend'])->name('users.toggle-suspend');
    Route::get('/roles', [App\Http\Controllers\UserController::class, 'rolesIndex'])->name('roles');
    Route::get('/reports/user-activity', [App\Http\Controllers\ITReportsController::class, 'userActivity'])->name('reports.user_activity');
    Route::get('/reports/user-activity/pdf', [App\Http\Controllers\ITReportsController::class, 'exportUserActivityPdf'])->name('reports.user_activity.pdf');
    Route::get('/reports/security-incident', [App\Http\Controllers\ITReportsController::class, 'securityIncident'])->name('reports.security_incident');
    Route::get('/reports/security-incident/pdf', [App\Http\Controllers\ITReportsController::class, 'exportSecurityIncidentPdf'])->name('reports.security_incident.pdf');
});

Route::middleware(['auth', 'finance_admin'])->prefix('finance_admin')->name('finance_admin.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'financeAdminDashboard'])->name('dashboard');
    Route::get('/payroll/create', [PayrollController::class, 'create'])->name('payroll.create');
    Route::get('/payroll/history', [PayrollController::class, 'history'])->name('payroll.history');
    Route::get('/payroll/pending-approvals', [PayrollController::class, 'pendingApprovals'])->name('payroll.pending_approvals');
    Route::get('/payroll/discrepancy-review', [PayrollController::class, 'discrepancyReview'])->name('payroll.discrepancy_review');
    Route::post('/payroll/{payroll}/approve', [PayrollController::class, 'approve'])->name('payroll.approve');
    Route::post('/payroll/{payroll}/flag', [PayrollController::class, 'flag'])->name('payroll.flag');
    Route::get('/deductions/government-contributions', [ReportsController::class, 'governmentContributions'])->name('deductions.government');
    Route::get('/deductions/loans', [ReportsController::class, 'loanDeductions'])->name('deductions.loans');
    Route::get('/deductions/other', [ReportsController::class, 'otherDeductions'])->name('deductions.other');
    Route::get('/allowances/pending-claims', [AllowanceClaimController::class, 'financePending'])->name('allowances.pending');
    Route::get('/allowances/approved-claims', [AllowanceClaimController::class, 'financeApproved'])->name('allowances.approved');
    Route::patch('/allowances/{claim}/review', [AllowanceClaimController::class, 'financeReview'])->name('allowances.review');
    Route::get('/loans', [EmployeeLoanController::class, 'financeIndex'])->name('loans.index');
    Route::patch('/loans/{loan}/review', [EmployeeLoanController::class, 'financeReview'])->name('loans.review');
    Route::patch('/loans/{loan}/disburse', [EmployeeLoanController::class, 'markDisbursed'])->name('loans.disburse');
    Route::get('/reports/payroll-summary', [ReportsController::class, 'payrollSummary'])->name('reports.payroll_summary');
    Route::get('/reports/government-remittance', [ReportsController::class, 'governmentRemittance'])->name('reports.government_remittance');
    Route::get('/reports/tax-bIR', [ReportsController::class, 'taxBIR'])->name('reports.tax_bir');
    Route::get('/reports/payroll-cost-trends', [ReportsController::class, 'payrollCostTrends'])->name('reports.cost_trends');
});

Route::post('/profile/photo', [App\Http\Controllers\ProfileController::class, 'updatePhoto'])->name('profile.photo.update');

Route::post('/logout', function (Illuminate\Http\Request $request) {
    if ($request->session()->has('superadmin_id')) {
        \App\Services\AuditLogger::log('Logged Out', 'Superadmin logged out of the system.');
        $request->session()->forget(['superadmin_id', 'superadmin_username']);
    } else {
        \App\Services\AuditLogger::log('Logged Out', 'User logged out of the system.');
        Illuminate\Support\Facades\Auth::logout();
    }
    $request->session()->invalidate();
    $request->session()->regenerateToken();
    return redirect()->route('login');
})->name('logout');
