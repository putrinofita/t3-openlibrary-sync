<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBookRequest;
use App\Http\Requests\UpdateBookRequest;
use App\Models\Book;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * [ASUMSI] Mengembalikan respons JSON RESTful (API) karena proyek ini adalah backend sinkronisasi
 * Open Library dan `bootstrap/app.php` sudah mengonfigurasi rendering exception JSON untuk `api/*`.
 * Atribut model dikembalikan langsung tanpa ApiResource/JsonResource tambahan (di luar scope minimum).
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
        $book = Book::create($request->validated());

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
        $book->update($request->validated());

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
