<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Leave\RejectLeaveRequest;
use App\Http\Requests\Leave\RevokeLeaveRequest;
use App\Http\Requests\Leave\StoreLeaveRequest;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Services\LeaveService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeaveController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly LeaveService $leaveService)
    {
    }

    public function myQuota(Request $request): JsonResponse
    {
        $user = $request->user();
        $year = (int) $request->query('year', now('Asia/Jakarta')->format('Y'));

        if ($user->isAdminHrd() && $request->filled('employee_id')) {
            $employee = Employee::findOrFail((int) $request->query('employee_id'));
        } else {
            $employee = $user->employee;
            if (! $employee) {
                throw new BusinessRuleException('Profil karyawan tidak ditemukan.', 'FORBIDDEN', 403);
            }
        }

        $quota = $this->leaveService->getOrCreateQuota($employee, $year);

        return response()->json([
            'success' => true,
            'message' => 'Kuota cuti berhasil diambil',
            'data' => [
                'year' => $quota->year,
                'total_days' => $quota->total_days,
                'used_days' => $quota->used_days,
                'remaining_days' => $quota->total_days - $quota->used_days,
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $employee = $request->user()->employee;
        if (! $employee) {
            throw new BusinessRuleException('Profil karyawan tidak ditemukan.', 'FORBIDDEN', 403);
        }

        $requests = LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (LeaveRequest $lr) => $this->formatLeaveRequest($lr));

        return response()->json([
            'success' => true,
            'message' => 'Daftar pengajuan izin/cuti berhasil diambil',
            'data' => $requests,
        ]);
    }

    public function store(StoreLeaveRequest $request): JsonResponse
    {
        $employee = $request->user()->employee;
        if (! $employee) {
            throw new BusinessRuleException('Profil karyawan tidak ditemukan.', 'FORBIDDEN', 403);
        }

        $leaveRequest = $this->leaveService->submit(
            $employee,
            $request->validated(),
            $request->file('attachment')
        );

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan berhasil dikirim',
            'data' => $this->formatLeaveRequest($leaveRequest),
        ], 201);
    }

    public function cancel(Request $request, LeaveRequest $leaveRequest): JsonResponse
    {
        $this->authorize('cancel', $leaveRequest);

        $cancelled = $this->leaveService->cancelByEmployee($leaveRequest, $request->user()->id);

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan berhasil dibatalkan',
            'data' => $this->formatLeaveRequest($cancelled),
        ]);
    }

    public function attachment(LeaveRequest $leaveRequest): StreamedResponse
    {
        $this->authorize('viewAttachment', $leaveRequest);

        $path = $leaveRequest->attachment_path;
        if (! $path || ! Storage::disk('local')->exists($path)) {
            abort(404, 'Lampiran tidak ditemukan.');
        }

        $ext = pathinfo($path, PATHINFO_EXTENSION) ?: 'bin';
        $mime = match ($ext) {
            'pdf' => 'application/pdf',
            'png' => 'image/png',
            default => 'image/jpeg',
        };

        return Storage::disk('local')->response($path, null, [
            'Content-Type' => $mime,
            'Content-Disposition' => sprintf('attachment; filename="lampiran-%d.%s"', $leaveRequest->id, $ext),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function adminIndex(Request $request): JsonResponse
    {
        $query = LeaveRequest::query()
            ->with(['employee.department:id,code,name', 'employee.position:id,code,name'])
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('created_at');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($type = $request->query('type')) {
            $query->where('type', $type);
        }

        if ($departmentId = $request->query('department_id')) {
            $query->whereHas('employee', fn ($q) => $q->where('department_id', (int) $departmentId));
        }

        $items = $query->get()->map(function (LeaveRequest $lr) {
            $formatted = $this->formatLeaveRequest($lr);
            $formatted['employee'] = $lr->employee?->only(['id', 'employee_code', 'full_name']);
            $formatted['department'] = $lr->employee?->department?->only(['id', 'name']);

            return $formatted;
        });

        return response()->json([
            'success' => true,
            'message' => 'Daftar pengajuan izin/cuti seluruh karyawan berhasil diambil',
            'data' => $items,
        ]);
    }

    public function approve(Request $request, LeaveRequest $leaveRequest): JsonResponse
    {
        $request->validate(['approval_notes' => ['nullable', 'string', 'max:255']]);

        $approved = $this->leaveService->approve(
            $leaveRequest,
            $request->user()->id,
            $request->input('approval_notes')
        );

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan berhasil disetujui',
            'data' => $this->formatLeaveRequest($approved),
        ]);
    }

    public function reject(RejectLeaveRequest $request, LeaveRequest $leaveRequest): JsonResponse
    {
        $rejected = $this->leaveService->reject(
            $leaveRequest,
            $request->user()->id,
            $request->validated('rejection_reason')
        );

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan berhasil ditolak',
            'data' => $this->formatLeaveRequest($rejected),
        ]);
    }

    public function revoke(RevokeLeaveRequest $request, LeaveRequest $leaveRequest): JsonResponse
    {
        $revoked = $this->leaveService->revokeByAdmin(
            $leaveRequest,
            $request->user()->id,
            $request->validated('reason')
        );

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan berhasil dibatalkan (revoke) dan kuota telah diperbarui',
            'data' => $this->formatLeaveRequest($revoked),
        ]);
    }

    private function formatLeaveRequest(LeaveRequest $lr): array
    {
        return [
            'id' => $lr->id,
            'employee_id' => $lr->employee_id,
            'type' => $lr->type,
            'start_date' => $lr->start_date?->format('Y-m-d'),
            'end_date' => $lr->end_date?->format('Y-m-d'),
            'effective_days' => $lr->effective_days,
            'reason' => $lr->reason,
            'status' => $lr->status,
            'approval_notes' => $lr->approval_notes,
            'rejection_reason' => $lr->rejection_reason,
            'cancellation_reason' => $lr->cancellation_reason,
            'has_attachment' => $lr->attachment_path !== null,
            'attachment_url' => $lr->attachment_path ? "/api/v1/leave-requests/{$lr->id}/attachment" : null,
            'created_at' => $lr->created_at?->setTimezone('Asia/Jakarta')->toIso8601String(),
        ];
    }
}
