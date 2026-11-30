<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $this->unauthenticatedResponse($request);
        }

        $employee = $user->employee;
        $isEmployeeActive = $employee ? $employee->status === 'active' : ($user->role === 'admin_hrd');

        if (! $user->is_active || ! $isEmployeeActive) {
            if (Auth::guard('web')->check()) {
                Auth::guard('web')->logout();
            }

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return $this->unauthenticatedResponse($request);
        }

        return $next($request);
    }

    private function unauthenticatedResponse(Request $request): Response
    {
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json([
                'success' => false,
                'message' => 'Sesi tidak valid atau akun Anda tidak aktif.',
                'error_code' => 'UNAUTHENTICATED',
            ], 401);
        }

        return redirect()->route('login')->withErrors([
            'identifier' => 'Sesi tidak valid atau akun Anda tidak aktif.',
        ]);
    }
}
