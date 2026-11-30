<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PageController extends Controller
{
    public function home(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->route('login');
        }

        return redirect($user->isAdminHrd() ? '/admin/dashboard' : '/employee/dashboard');
    }

    public function login(Request $request): View|RedirectResponse
    {
        if ($request->user()) {
            return redirect($request->user()->isAdminHrd() ? '/admin/dashboard' : '/employee/dashboard');
        }

        return view('auth.login');
    }

    public function profile(): View
    {
        return view('profile.index');
    }

    public function employeeDashboard(): View
    {
        return view('employee.dashboard');
    }

    public function employeeAttendances(): View
    {
        return view('employee.attendances');
    }

    public function employeeLeaves(): View
    {
        return view('employee.leaves');
    }

    public function adminDashboard(): View
    {
        return view('admin.dashboard');
    }

    public function adminDepartments(): View
    {
        return view('admin.departments');
    }

    public function adminEmployees(): View
    {
        return view('admin.employees');
    }

    public function adminShifts(): View
    {
        return view('admin.shifts');
    }

    public function adminAttendances(): View
    {
        return view('admin.attendances');
    }

    public function adminLeaves(): View
    {
        return view('admin.leaves');
    }

    public function adminReports(): View
    {
        return view('admin.reports');
    }
}
