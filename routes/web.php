<?php

use App\Http\Controllers\Web\PageController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PageController::class, 'home'])->name('home');
Route::get('/login', [PageController::class, 'login'])->name('login');

Route::middleware(['auth', 'active.user'])->group(function () {
    Route::get('/profile', [PageController::class, 'profile'])->name('profile');

    Route::prefix('employee')->group(function () {
        Route::get('/dashboard', [PageController::class, 'employeeDashboard'])->name('employee.dashboard');
        Route::get('/attendances', [PageController::class, 'employeeAttendances'])->name('employee.attendances');
        Route::get('/leaves', [PageController::class, 'employeeLeaves'])->name('employee.leaves');
    });

    Route::prefix('admin')->middleware('role:admin_hrd')->group(function () {
        Route::get('/dashboard', [PageController::class, 'adminDashboard'])->name('admin.dashboard');
        Route::get('/master/departments', [PageController::class, 'adminDepartments'])->name('admin.departments');
        Route::get('/master/employees', [PageController::class, 'adminEmployees'])->name('admin.employees');
        Route::get('/schedules/shifts', [PageController::class, 'adminShifts'])->name('admin.shifts');
        Route::get('/attendances', [PageController::class, 'adminAttendances'])->name('admin.attendances');
        Route::get('/leaves', [PageController::class, 'adminLeaves'])->name('admin.leaves');
        Route::get('/reports', [PageController::class, 'adminReports'])->name('admin.reports');
    });
});
