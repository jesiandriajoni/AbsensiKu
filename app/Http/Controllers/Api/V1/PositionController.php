<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\PositionRequest;
use App\Models\Position;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PositionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Position::query()->withCount('employees')->orderBy('name');

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        if ($request->has('is_active') && $request->query('is_active') !== '') {
            $query->where('is_active', filter_var($request->query('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        return response()->json([
            'success' => true,
            'message' => 'Daftar jabatan berhasil diambil',
            'data' => $query->get(),
        ]);
    }

    public function store(PositionRequest $request): JsonResponse
    {
        $position = Position::create($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Jabatan berhasil dibuat',
            'data' => $position,
        ], 201);
    }

    public function update(PositionRequest $request, Position $position): JsonResponse
    {
        $position->update($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Jabatan berhasil diperbarui',
            'data' => $position->fresh(),
        ]);
    }

    public function destroy(Position $position): JsonResponse
    {
        if ($position->employees()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Jabatan tidak dapat dihapus karena masih direferensikan oleh karyawan.',
                'error_code' => 'RESOURCE_IN_USE',
            ], 409);
        }

        $position->delete();

        return response()->json([
            'success' => true,
            'message' => 'Jabatan berhasil dihapus',
            'data' => null,
        ]);
    }
}
