<?php

namespace App\Services\OpenLibrary;

use App\Data\OpenLibraryBookData;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Mapper untuk mengonversi item `docs` dari Open Library `/search.json`
 * menjadi DTO `OpenLibraryBookData` yang selaras dengan `App\Models\Book`.
 *
 * Catatan anomali field (catatan: `storage/app/samples/openlibrary_laravel.json` tidak
 * ditemukan di repo ini, sehingga anomali didokumentasikan berdasarkan skema Open Library
 * `/search.json` dan kontrak kolom `books`):
 * 1. `work_key` vs `key`: pada `/search.json` Open Library, identifier work umumnya
 *    berada di field `key` (mis. `/works/OL12345W`), bukan `work_key`. Di beberapa
 *    varian payload, `work_key` bisa berupa array (mis. `["/works/OL12345W"]`).
 *    Mapper membaca `work_key` terlebih dahulu lalu fallback ke `key`.
 * 2. `title`: dapat hilang, `null`, bukan string, berisi spasi berlebih, atau melebihi
 *    batas kolom `string(255)`. Record tanpa `title` valid dilewati (`null`).
 * 3. `author_name`: bertipe `array<string>` (bisa banyak penulis), bisa juga tidak ada,
 *    `null`, array kosong `[]`, berisi elemen kosong/non-string, duplikat, atau pada
 *    kasus tepi berupa string tunggal. Dinormalisasi ke string dipisahkan koma atau `null`.
 * 4. `first_publish_year`: dapat hilang, `null`, berupa string numerik (`"2016"`),
 *    format tidak valid (`"c. 2016"`, `"unknown"`), float, atau di luar rentang
 *    kolom `unsignedSmallInteger` (`0..65535`).
 * 5. `synced_at`: tidak dikirim oleh Open Library API sehingga selalu dinormalisasi
 *    di sisi aplikasi ke `CarbonImmutable` berzona waktu UTC.
 */
class OpenLibraryBookMapper
{
    private const MAX_STRING_LENGTH = 255;

    private const MIN_YEAR = 0;

    private const MAX_YEAR = 65535;

    /**
     * Petakan satu dokumen Open Library menjadi DTO `OpenLibraryBookData`.
     * Mengembalikan `null` jika field wajib (`external_id` atau `title`) tidak valid.
     *
     * @param  array<string, mixed>  $doc
     */
    public function map(array $doc, DateTimeInterface|string|null $syncedAt = null): ?OpenLibraryBookData
    {
        $externalId = $this->extractExternalId($doc);
        $title = $this->normalizeTitle($doc['title'] ?? null);

        if ($externalId === null || $title === null) {
            return null;
        }

        return new OpenLibraryBookData(
            externalId: $externalId,
            title: $title,
            authorName: $this->normalizeAuthorName($doc['author_name'] ?? null),
            firstPublishYear: $this->normalizeFirstPublishYear($doc['first_publish_year'] ?? null),
            syncedAt: $this->normalizeSyncedAt($syncedAt),
        );
    }

    /**
     * Petakan sekumpulan dokumen Open Library sekaligus dan lewati record tidak valid.
     *
     * @param  iterable<mixed>  $docs
     * @return list<OpenLibraryBookData>
     */
    public function mapMany(iterable $docs, DateTimeInterface|string|null $syncedAt = null): array
    {
        $normalizedSyncedAt = $this->normalizeSyncedAt($syncedAt);
        $mapped = [];

        foreach ($docs as $doc) {
            if (! is_array($doc)) {
                continue;
            }

            $item = $this->map($doc, $normalizedSyncedAt);

            if ($item !== null) {
                $mapped[] = $item;
            }
        }

        return $mapped;
    }

    /**
     * Ambil `external_id` dari `work_key` dengan fallback ke `key`.
     *
     * [ASUMSI] Prefix seperti `/works/` dipertahankan apa adanya agar tetap unik dan kanonik.
     *
     * @param  array<string, mixed>  $doc
     */
    private function extractExternalId(array $doc): ?string
    {
        $candidate = $this->extractFirstNonEmptyString($doc['work_key'] ?? null)
            ?? $this->extractFirstNonEmptyString($doc['key'] ?? null);

        if ($candidate === null) {
            return null;
        }

        return mb_substr($candidate, 0, self::MAX_STRING_LENGTH);
    }

    private function extractFirstNonEmptyString(mixed $value): ?string
    {
        if (is_string($value)) {
            $trimmed = trim($value);

            return $trimmed === '' ? null : $trimmed;
        }

        if (is_array($value)) {
            foreach ($value as $item) {
                if (is_string($item)) {
                    $trimmed = trim($item);

                    if ($trimmed !== '') {
                        return $trimmed;
                    }
                }
            }
        }

        return null;
    }

    private function normalizeTitle(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        // [ASUMSI] Dipotong ke 255 karakter agar sesuai dengan kolom `books.title`.
        return mb_substr($trimmed, 0, self::MAX_STRING_LENGTH);
    }

    private function normalizeAuthorName(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $items = is_array($value) ? $value : (is_string($value) ? [$value] : []);
        $authors = [];

        foreach ($items as $item) {
            if (! is_string($item)) {
                continue;
            }

            $trimmed = trim($item);

            if ($trimmed !== '' && ! in_array($trimmed, $authors, true)) {
                $authors[] = $trimmed;
            }
        }

        if ($authors === []) {
            return null;
        }

        // [ASUMSI] Daftar penulis digabung dengan ", " dan dipotong ke 255 karakter agar sesuai kolom `books.author_name`.
        return mb_substr(implode(', ', $authors), 0, self::MAX_STRING_LENGTH);
    }

    private function normalizeFirstPublishYear(mixed $value): ?int
    {
        $year = null;

        if (is_int($value)) {
            $year = $value;
        } elseif (is_string($value)) {
            $trimmed = trim($value);

            if ($trimmed !== '' && ctype_digit($trimmed)) {
                $year = (int) $trimmed;
            }
        }

        if ($year === null || $year < self::MIN_YEAR || $year > self::MAX_YEAR) {
            return null;
        }

        return $year;
    }

    /**
     * Normalisasi `synced_at` ke UTC `CarbonImmutable`.
     *
     * [ASUMSI] Menggunakan UTC agar selaras dengan `config/app.php` (`timezone => 'UTC'`).
     */
    private function normalizeSyncedAt(DateTimeInterface|string|null $syncedAt): CarbonImmutable
    {
        if ($syncedAt === null) {
            return CarbonImmutable::now('UTC');
        }

        if ($syncedAt instanceof DateTimeInterface) {
            return CarbonImmutable::instance($syncedAt)->utc();
        }

        $trimmed = trim($syncedAt);

        if ($trimmed === '') {
            return CarbonImmutable::now('UTC');
        }

        try {
            return CarbonImmutable::parse($trimmed)->utc();
        } catch (\Throwable $e) {
            throw new InvalidArgumentException("Format synced_at tidak valid: {$syncedAt}", 0, $e);
        }
    }
}
