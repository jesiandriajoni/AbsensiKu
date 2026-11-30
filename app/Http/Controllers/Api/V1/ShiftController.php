<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Shift\ShiftAssignmentRequest;
use App\Http\Requests\Shift\ShiftRequest;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Services\ShiftService;

class ShiftController extends Controller
{
    public function __construct(private readonly ShiftService $shiftService)
    {
    }

    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Daftar template shift berhasil diambil',
            'data' => Shift::query()->orderBy('name')->get(),
        ]);
    }

    public function store(ShiftRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['is_overnight'] = $data['clock_out_time'] < $data['clock_in_time'];

        $shift = Shift::create($data);

        return response()->json([
            'success' => true,
            'message' => 'Template shift berhasil dibuat',
            'data' => $shift,
        ], 201);
    }

    public function update(ShiftRequest $request, Shift $shift): JsonResponse
    {
        $data = $request->validated();
        $data['is_overnight'] = $data['clock_out_time'] < $data['clock_in_time'];

        $shift->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Template shift berhasil diperbarui',
            'data' => $shift->fresh(),
        ]);
    }

    public function destroy(Shift $shift): JsonResponse
    {
        $hasActiveAssignments = $shift->assignments()
            ->where(function ($q) {
                $q->whereNull('effective_to')
                    ->orWhere('effective_to', '>=', now('Asia/Jakarta')->format('Y-m-d'));
            })
            ->exists();

        if ($hasActiveAssignments) {
            return response()->json([
                'success' => false,
                'message' => 'Template shift masih digunakan pada jadwal aktif.',
                'error_code' => 'RESOURCE_IN_USE',
            ], 409);
        }

        $shift->delete();

        return response()->json([
            'success' => true,
            'message' => 'Template shift berhasil dihapus',
            'data' => null,
        ]);
    }

    public function assignments(Request $request): JsonResponse
    {
        $query = ShiftAssignment::query()
            ->with(['employee:id,employee_code,full_name', 'shift:id,code,name,clock_in_time,clock_out_time'])
            ->orderByDesc('effective_from');

        if ($employeeId = $request->query('employee_id')) {
            $query->where('employee_id', (int) $employeeId);
        }

        if ($date = $request->query('date')) {
            $query->where('effective_from', '<=', $date)
                ->where(function ($q) use ($date) {
                    $q->whereNull('effective_to')->orWhere('effective_to', '>=', $date);
                });
        }

        return response()->json([
            'success' => true,
            'message' => 'Daftar jadwal shift berhasil diambil',
            'data' => $query->get(),
        ]);
    }

    public function assign(ShiftAssignmentRequest $request): JsonResponse
    {
        $created = $this->shiftService->assignShift($request->validated(), $request->user()->id);

        return response()->json([
            'success' => true,
            'message' => 'Jadwal shift berhasil ditetapkan',
            'data' => $created,
        ], 201);
    }
}
