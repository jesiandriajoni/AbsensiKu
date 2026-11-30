<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Shift\HolidayRequest;
use App\Models\Holiday;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HolidayController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Holiday::query()->orderBy('date');

        if ($year = $request->query('year')) {
            $query->whereYear('date', (int) $year);
        }

        return response()->json([
            'success' => true,
            'message' => 'Daftar hari libur berhasil diambil',
            'data' => $query->get(),
        ]);
    }

    public function store(HolidayRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['created_by'] = $request->user()->id;

        $holiday = Holiday::create($data);

        return response()->json([
            'success' => true,
            'message' => 'Hari libur berhasil ditambahkan',
            'data' => $holiday,
        ], 201);
    }

    public function destroy(Holiday $holiday): JsonResponse
    {
        $holiday->delete();

        return response()->json([
            'success' => true,
            'message' => 'Hari libur berhasil dihapus',
            'data' => null,
        ]);
    }
}
