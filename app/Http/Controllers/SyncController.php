<?php

namespace App\Http\Controllers;

use App\Http\Requests\TriggerSyncRequest;
use App\Jobs\SyncBooksJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Throwable;

/**
 * Controller untuk memicu sinkronisasi buku Open Library secara RESTful.
 *
 * [ASUMSI] Endpoint bersifat asinkron: men-dispatch `SyncBooksJob` ke queue default
 * dan langsung mengembalikan `202 Accepted` (bukan menunggu proses HTTP eksternal selesai).
 * Respons memakai JSON datar agar konsisten dengan `BookController` dan `SyncLogController`.
 */
class SyncController extends Controller
{
    /**
     * Jadwalkan sinkronisasi buku dari Open Library.
     */
    public function store(TriggerSyncRequest $request): JsonResponse
    {
        $query = $request->searchQuery();

        try {
            SyncBooksJob::dispatch(query: $query);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Gagal menjadwalkan sinkronisasi.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return response()->json([
            'message' => 'Sinkronisasi buku telah dijadwalkan.',
            'query' => $query,
            'status' => 'queued',
        ], Response::HTTP_ACCEPTED);
    }
}
