<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBookRequest;
use App\Http\Requests\UpdateBookRequest;
use App\Models\Book;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/**
- [ASUMSI] Mengembalikan respons JSON RESTful (API) karena proyek ini adalah backend sinkronisasi
- Open Library dan `bootstrap/app.php` sudah mengonfigurasi rendering exception JSON untuk `api/*`.
- Atribut model dikembalikan langsung tanpa ApiResource/JsonResource tambahan (di luar scope minimum).
 */
class BookController extends Controller
{
    /**
     * Tampilkan daftar buku dengan pagination.
     */
    public function index(Request $request): JsonResponse
    {
        // [ASUMSI] Default pagination 15 item per halaman; dapat diatur lewat query `per_page` (1..100).
        $perPage = max(1, min((int) $request->integer('per_page', 15), 100));

        $books = Book::query()
            ->latest('id')
            ->paginate($perPage);

        return response()->json($books);
    }

    /**
     * Simpan data buku baru.
     */
    public function store(StoreBookRequest $request): JsonResponse
    {
        try {
            $book = Book::create($request->validated());
        } catch (UniqueConstraintViolationException) {
            return response()->json([
                'message' => 'Nilai external_id sudah digunakan.',
            ], Response::HTTP_CONFLICT);
        }

        return response()->json($book, Response::HTTP_CREATED);
    }

    /**
     * Tampilkan detail satu buku berdasarkan implicit route model binding.
     */
    public function show(Book $book): JsonResponse
    {
        return response()->json($book);
    }

    /**
     * Perbarui data buku yang sudah ada.
     */
    public function update(UpdateBookRequest $request, Book $book): JsonResponse
    {
        $validated = $request->validated();

        if (
            array_key_exists('synced_at', $validated) &&
            $validated['synced_at'] !== null &&
            $book->synced_at !== null &&
            Carbon::parse($validated['synced_at'])->lt(Carbon::parse($book->synced_at))
        ) {
            return response()->json([
                'message' => 'Pembaruan diabaikan karena synced_at lebih lama dari data tersimpan (Last-Write-Wins).',
                'data' => $book,
            ], Response::HTTP_CONFLICT);
        }

        try {
            $book->update($validated);
        } catch (UniqueConstraintViolationException) {
            return response()->json([
                'message' => 'Nilai external_id sudah digunakan.',
            ], Response::HTTP_CONFLICT);
        }

        return response()->json($book);
    }

    /**
     * Hapus data buku.
     */
    public function destroy(Book $book): Response
    {
        $book->delete();

        // [ASUMSI] Mengembalikan 204 No Content sesuai konvensi RESTful API untuk operasi DELETE.
        return response()->noContent();
    }
}