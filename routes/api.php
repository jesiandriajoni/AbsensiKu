<?php

use App\Http\Controllers\Api\V1\AttendanceController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DepartmentController;
use App\Http\Controllers\Api\V1\EmployeeController;
use App\Http\Controllers\Api\V1\HolidayController;
use App\Http\Controllers\Api\V1\LeaveController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PositionController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\ShiftController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('throttle:api')->group(function () {
    // Public Auth
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

    // Authenticated & Active Users
    Route::middleware(['auth:sanctum', 'active.user'])->group(function () {
        // Auth & Profile
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::put('/auth/password', [AuthController::class, 'updatePassword']);

        // Attendance (Employee & Admin with employee profile)
        Route::get('/attendances/today', [AttendanceController::class, 'today']);
        Route::post('/attendances/clock-in', [AttendanceController::class, 'clockIn'])->middleware('throttle:attendance');
        Route::post('/attendances/clock-out', [AttendanceController::class, 'clockOut'])->middleware('throttle:attendance');
        Route::get('/attendances/{attendance}/photo/{type}', [AttendanceController::class, 'photo']);
        Route::get('/attendances/history', [AttendanceController::class, 'history']);

        // Leave & Quota (Employee)
        Route::get('/leave-quotas/me', [LeaveController::class, 'myQuota']);
        Route::get('/leave-requests', [LeaveController::class, 'index']);
        Route::post('/leave-requests', [LeaveController::class, 'store'])->middleware('throttle:leave-submit');
        Route::post('/leave-requests/{leaveRequest}/cancel', [LeaveController::class, 'cancel']);
        Route::get('/leave-requests/{leaveRequest}/attachment', [LeaveController::class, 'attachment']);

        // In-App Notifications
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markRead']);
        Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);

        // Admin / HRD Only
        Route::middleware('role:admin_hrd')->group(function () {
            // Master Departments & Positions
            Route::get('/departments', [DepartmentController::class, 'index']);
            Route::post('/departments', [DepartmentController::class, 'store']);
            Route::put('/departments/{department}', [DepartmentController::class, 'update']);
            Route::delete('/departments/{department}', [DepartmentController::class, 'destroy']);

            Route::get('/positions', [PositionController::class, 'index']);
            Route::post('/positions', [PositionController::class, 'store']);
            Route::put('/positions/{position}', [PositionController::class, 'update']);
            Route::delete('/positions/{position}', [PositionController::class, 'destroy']);

            // Master Employees
            Route::get('/employees', [EmployeeController::class, 'index']);
            Route::post('/employees', [EmployeeController::class, 'store']);
            Route::put('/employees/{employee}', [EmployeeController::class, 'update']);
            Route::patch('/employees/{employee}/status', [EmployeeController::class, 'updateStatus']);

            // Shifts, Assignments & Holidays
            Route::get('/shifts', [ShiftController::class, 'index']);
            Route::post('/shifts', [ShiftController::class, 'store']);
            Route::put('/shifts/{shift}', [ShiftController::class, 'update']);
            Route::delete('/shifts/{shift}', [ShiftController::class, 'destroy']);
            Route::get('/shift-assignments', [ShiftController::class, 'assignments']);
            Route::post('/shift-assignments', [ShiftController::class, 'assign']);

            Route::get('/holidays', [HolidayController::class, 'index']);
            Route::post('/holidays', [HolidayController::class, 'store']);
            Route::delete('/holidays/{holiday}', [HolidayController::class, 'destroy']);

            // Attendance Correction & Audits
            Route::put('/attendances/{attendance}/correct', [AttendanceController::class, 'correct']);
            Route::get('/attendances/{attendance}/audits', [AttendanceController::class, 'audits']);

            // Leave Approval & Revoke
            Route::get('/admin/leave-requests', [LeaveController::class, 'adminIndex']);
            Route::post('/admin/leave-requests/{leaveRequest}/approve', [LeaveController::class, 'approve']);
            Route::post('/admin/leave-requests/{leaveRequest}/reject', [LeaveController::class, 'reject']);
            Route::post('/admin/leave-requests/{leaveRequest}/revoke', [LeaveController::class, 'revoke']);

            // Dashboard & Reports
            Route::get('/admin/dashboard/summary', [ReportController::class, 'dashboardSummary']);
            Route::get('/admin/reports/attendances', [ReportController::class, 'attendances']);
            Route::get('/admin/reports/attendances/export', [ReportController::class, 'export'])->middleware('throttle:report-export');
        });
    });
});
