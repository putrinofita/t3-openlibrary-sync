<?php

namespace App\Services\OpenLibrary;

use App\Data\OpenLibraryBookData;
use App\Models\Book;
use App\Models\SyncLog;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Orkestrasi sinkronisasi buku dari Open Library ke tabel `books` dan pencatatan ke `sync_logs`.
 *
 * - Deduplikasi berbasis `external_id` (dipetakan mapper dari `work_key`, fallback ke `key`).
 * - Aturan konflik last-write-wins berdasarkan timestamp `synced_at` (UTC):
 *   - Dalam satu batch: bila ada `external_id` duplikat, record dengan `synced_at` lebih baru
 *     (atau sama dengan urutan belakangan) yang dipertahankan.
 *   - Terhadap database: record yang sudah ada hanya ditimpa bila `existing.synced_at` bernilai
 *     `null` atau `incoming.synced_at >= existing.synced_at` (dan ada perubahan atribut).
 * - [ASUMSI] Pengecualian (timeout, HTTP 429, error lainnya) tetap di-rethrow setelah dicatat
 *   ke `sync_logs` agar `SyncBooksJob` dapat menjalankan mekanisme retry/backoff queue.
 * - [ASUMSI] `error_message` tidak dipotong panjangnya karena kolom `sync_logs.error_message`
 *   bertipe `text`.
 */
class OpenLibrarySyncService
{
    public function __construct(
        private readonly OpenLibraryClient $client,
        private readonly OpenLibraryBookMapper $mapper,
    ) {}

    /**
     * Jalankan satu proses sinkronisasi dan simpan ringkasannya ke `sync_logs`.
     *
     * @param  list<string>|null  $fields
     *
     * @throws ConnectionException
     * @throws RequestException
     * @throws Throwable
     */
    public function sync(
        string $query = 'laravel',
        ?int $limit = null,
        ?int $page = null,
        ?array $fields = null,
        DateTimeInterface|string|null $syncedAt = null,
    ): SyncLog {
        $startedAt = CarbonImmutable::now('UTC');

        $syncLog = SyncLog::create([
            'started_at' => $startedAt,
            'finished_at' => null,
            'total_fetched' => 0,
            'total_inserted' => 0,
            'total_updated' => 0,
            'error_message' => null,
        ]);

        $totalFetched = 0;
        $totalInserted = 0;
        $totalUpdated = 0;

        try {
            $docs = $this->client->searchDocs($query, $limit, $page, $fields);
            $totalFetched = count($docs);

            $effectiveSyncedAt = $syncedAt ?? CarbonImmutable::now('UTC');
            $mapped = $this->mapper->mapMany($docs, $effectiveSyncedAt);
            $deduplicated = $this->deduplicateBatch($mapped);

            if ($deduplicated !== []) {
                [$totalInserted, $totalUpdated] = $this->persistLastWriteWins($deduplicated);
            }

            $syncLog->update([
                'finished_at' => CarbonImmutable::now('UTC'),
                'total_fetched' => $totalFetched,
                'total_inserted' => $totalInserted,
                'total_updated' => $totalUpdated,
                'error_message' => null,
            ]);

            return $syncLog->fresh();
        } catch (Throwable $e) {
            $syncLog->update([
                'finished_at' => CarbonImmutable::now('UTC'),
                'total_fetched' => $totalFetched,
                'total_inserted' => 0,
                'total_updated' => 0,
                'error_message' => $this->formatErrorMessage($e),
            ]);

            throw $e;
        }
    }

    /**
     * Deduplikasi item dalam satu batch berdasarkan `external_id` dengan aturan last-write-wins (`synced_at`).
     *
     * @param  list<OpenLibraryBookData>  $items
     * @return array<string, OpenLibraryBookData>
     */
    private function deduplicateBatch(array $items): array
    {
        $unique = [];

        foreach ($items as $item) {
            $existing = $unique[$item->externalId] ?? null;

            if ($existing === null || $item->syncedAt->greaterThanOrEqualTo($existing->syncedAt)) {
                $unique[$item->externalId] = $item;
            }
        }

        return $unique;
    }

    /**
     * Simpan item ke tabel `books` dalam transaksi dengan resolusi konflik last-write-wins.
     *
     * @param  array<string, OpenLibraryBookData>  $items
     * @return array{0: int, 1: int} [totalInserted, totalUpdated]
     */
    private function persistLastWriteWins(array $items): array
    {
        return DB::transaction(function () use ($items): array {
            $existingBooks = Book::query()
                ->whereIn('external_id', array_keys($items))
                ->get()
                ->keyBy('external_id');

            $inserted = 0;
            $updated = 0;

            foreach ($items as $externalId => $dto) {
                $existing = $existingBooks->get($externalId);

                if ($existing === null) {
                    Book::create($dto->toArray());
                    $inserted++;

                    continue;
                }

                // Aturan last-write-wins: lewati jika data masuk lebih lama dari data tersimpan.
                if ($existing->synced_at !== null && $dto->syncedAt->lessThan($existing->synced_at->utc())) {
                    continue;
                }

                $existing->fill($dto->toArray());

                if ($existing->isDirty()) {
                    $existing->save();
                    $updated++;
                }
            }

            return [$inserted, $updated];
        });
    }

    private function formatErrorMessage(Throwable $e): string
    {
        if ($e instanceof ConnectionException) {
            return trim("Timeout atau gagal terhubung ke Open Library: {$e->getMessage()}");
        }

        if ($e instanceof RequestException) {
            $status = $e->response->status();

            if ($status === 429) {
                return trim("Open Library rate limit (HTTP 429): {$e->getMessage()}");
            }

            return trim("Open Library mengembalikan HTTP {$status}: {$e->getMessage()}");
        }

        return trim($e->getMessage()) ?: $e::class;
    }
}
