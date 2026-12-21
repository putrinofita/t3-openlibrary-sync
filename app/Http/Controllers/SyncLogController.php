<?php

namespace App\Http\Controllers;

use App\Models\SyncLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Controller read-only untuk melihat riwayat sinkronisasi (`sync_logs`).
 *
 * [ASUMSI] Format respons JSON mengikuti `BookController` (paginator Laravel langsung
 * pada `index`, atribut model langsung pada `show`).
 */
class SyncLogController extends Controller
{
    /**
     * Tampilkan daftar riwayat sinkronisasi dengan pagination.
     */
    public function index(Request $request): JsonResponse
    {
        // [ASUMSI] Default pagination 15 item per halaman; dapat diatur lewat query `per_page` (1..100).
        $perPage = max(1, min((int) $request->integer('per_page', 15), 100));

        $syncLogs = SyncLog::query()
            ->latest('id')
            ->paginate($perPage);

        return response()->json($syncLogs);
    }

    /**
     * Tampilkan detail satu riwayat sinkronisasi.
     */
    public function show(SyncLog $syncLog): JsonResponse
    {
        return response()->json($syncLog);
    }
}
