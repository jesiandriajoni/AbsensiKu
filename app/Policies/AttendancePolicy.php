<?php

namespace App\Policies;

use App\Models\Attendance;
use App\Models\User;

class AttendancePolicy
{
    public function viewPhoto(User $user, Attendance $attendance): bool
    {
        if ($user->isAdminHrd()) {
            return true;
        }

        return $user->employee !== null
            && $attendance->employee_id === $user->employee->id;
    }
}
