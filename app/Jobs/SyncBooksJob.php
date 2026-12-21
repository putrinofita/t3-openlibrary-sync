<?php

namespace App\Jobs;

use App\Services\OpenLibrary\OpenLibraryClient;
use App\Services\OpenLibrary\OpenLibrarySyncService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

/**
 * Job queueable untuk menjalankan sinkronisasi buku dari Open Library.
 *
 * [ASUMSI] Konfigurasi `.env` dan `config/queue.php` tidak diubah.
 * Default project saat ini memakai `QUEUE_CONNECTION=database` dengan `retry_after = 90` detik,
 * sehingga `$timeout = 60` ditetapkan lebih kecil dari `retry_after` untuk menghindari eksekusi ganda.
 *
 * [ASUMSI] Kebijakan retry job: maksimal 3 percobaan dengan backoff eksponensial [10, 30, 60] detik.
 * Untuk HTTP 429, job memprioritaskan header `Retry-After` (jika tersedia) lalu fallback ke `backoff()`.
 * `ShouldBeUnique` mencegah penumpukan job identik yang dapat memicu HTTP 429 dan race condition.
 */
class SyncBooksJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /**
     * Jumlah maksimum percobaan eksekusi job.
     */
    public int $tries = 3;

    /**
     * Batas waktu eksekusi job dalam detik (< retry_after default 90 detik).
     */
    public int $timeout = 60;

    /**
     * Durasi lock keunikan job (detik) untuk mencegah dispatch duplikat simultan.
     */
    public int $uniqueFor = 120;

    /**
     * @param  list<string>|null  $fields
     */
    public function __construct(
        public readonly string $query = 'laravel',
        public readonly ?int $limit = null,
        public readonly ?int $page = null,
        public readonly ?array $fields = null,
    ) {}

    /**
     * Kunci keunikan job berdasarkan kata kunci pencarian (case-insensitive).
     */
    public function uniqueId(): string
    {
        return 'openlibrary-sync:'.md5(mb_strtolower(trim($this->query)));
    }

    /**
     * Jadwal jeda retry (dalam detik) untuk tiap percobaan gagal.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 30, 60];
    }

    /**
     * Jalankan sinkronisasi buku melalui OpenLibrarySyncService.
     *
     * @throws ConnectionException
     * @throws RequestException
     */
    public function handle(OpenLibrarySyncService $syncService): void
    {
        try {
            $syncService->sync(
                query: $this->query,
                limit: $this->limit,
                page: $this->page,
                fields: $this->fields,
            );
        } catch (RequestException $e) {
            $status = $e->response->status();

            if ($status === 429) {
                if ($this->job !== null && $this->attempts() < $this->tries) {
                    $delay = OpenLibraryClient::parseRetryAfterSeconds($e->response)
                        ?? $this->backoffDelayForAttempt();

                    $this->release($delay);

                    return;
                }

                throw $e;
            }

            // [ASUMSI] Error HTTP 4xx selain 429 dianggap permanen sehingga langsung ditandai gagal tanpa retry.
            if ($status >= 400 && $status < 500 && $this->job !== null) {
                $this->fail($e);

                return;
            }

            throw $e;
        } catch (ConnectionException $e) {
            // Timeout / error koneksi: rethrow agar queue menjalankan retry sesuai $tries dan backoff().
            throw $e;
        }
    }

    private function backoffDelayForAttempt(): int
    {
        $schedule = $this->backoff();
        $index = max(0, $this->attempts() - 1);

        return $schedule[$index] ?? $schedule[array_key_last($schedule)];
    }
}
