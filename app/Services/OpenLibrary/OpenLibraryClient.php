<?php

namespace App\Services\OpenLibrary;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;
use UnexpectedValueException;

/**
 * Client HTTP untuk Open Library Search API.
 *
 * [ASUMSI] Konfigurasi default diarahkan langsung ke `https://openlibrary.org`
 * tanpa menambah entri ke `config/services.php` agar tidak mengubah file di luar scope.
 * Nilai URL, timeout, retry, dan User-Agent tetap dapat di-inject lewat constructor.
 */
class OpenLibraryClient
{
    public function __construct(
        private readonly string $baseUrl = 'https://openlibrary.org',
        private readonly int $timeoutSeconds = 10,
        private readonly int $retryTimes = 2,
        private readonly int $retrySleepMs = 200,
        private readonly string $userAgent = 't3-openlibrary-sync/1.0',
        // [ASUMSI] Batas tunggu retry HTTP dijaga <= 5 detik agar tidak memblokir worker
        // melewati SyncBooksJob::$timeout (60s); jeda Retry-After yang lebih panjang
        // didelegasikan ke queue melalui SyncBooksJob::release($delay).
        private readonly int $maxRetrySleepMs = 5_000,
    ) {}

    /**
     * Ambil nilai header `Retry-After` (dalam detik) dari respons HTTP jika valid.
     * Mendukung format angka detik maupun tanggal HTTP-date.
     */
    public static function parseRetryAfterSeconds(Response $response, int $maxSeconds = 60): ?int
    {
        $header = trim($response->header('Retry-After'));

        if ($header === '') {
            return null;
        }

        if (ctype_digit($header)) {
            $seconds = (int) $header;

            return $seconds > 0 ? min($seconds, $maxSeconds) : null;
        }

        try {
            $retryAt = CarbonImmutable::parse($header)->utc();
            $diffSeconds = (int) ceil(CarbonImmutable::now('UTC')->diffInSeconds($retryAt, false));

            return $diffSeconds > 0 ? min($diffSeconds, $maxSeconds) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Panggil endpoint `/search.json` dan kembalikan payload JSON terdecode.
     *
     * Secara default `search()` mengirim `GET https://openlibrary.org/search.json?q=laravel`.
     * Retry hanya dijalankan untuk timeout/error koneksi (`ConnectionException`), HTTP 429,
     * dan HTTP 5xx dengan exponential backoff (atau header `Retry-After` pada HTTP 429).
     *
     * [ASUMSI] Parameter `fields` bersifat opsional; Open Library menyarankan
     * pembatasan field (mis. `['key', 'work_key', 'title', 'author_name', 'first_publish_year']`)
     * untuk memperkecil ukuran payload.
     *
     * @param  list<string>|null  $fields
     * @return array<string, mixed>
     *
     * @throws ConnectionException
     * @throws RequestException
     * @throws UnexpectedValueException
     */
    public function search(
        string $query = 'laravel',
        ?int $limit = null,
        ?int $page = null,
        ?array $fields = null,
    ): array {
        $params = ['q' => $query];

        if ($limit !== null) {
            $params['limit'] = $limit;
        }

        if ($page !== null) {
            $params['page'] = $page;
        }

        if ($fields !== null && $fields !== []) {
            $params['fields'] = implode(',', $fields);
        }

        $response = Http::baseUrl($this->baseUrl)
            ->timeout($this->timeoutSeconds)
            ->retry(
                $this->retryTimes,
                fn (int $attempt, mixed $exception): int => $this->retryDelayMs($attempt, $exception),
                fn (mixed $exception): bool => $this->shouldRetry($exception),
                throw: false,
            )
            ->withUserAgent($this->userAgent)
            ->acceptJson()
            ->get('/search.json', $params)
            ->throw();

        $payload = $response->json();

        if (! is_array($payload) || ! array_key_exists('docs', $payload) || ! is_array($payload['docs'])) {
            throw new UnexpectedValueException('Respons Open Library tidak memiliki array "docs" yang valid.');
        }

        return $payload;
    }

    /**
     * Ambil daftar dokumen buku mentah (`docs`) dari hasil pencarian Open Library.
     *
     * @param  list<string>|null  $fields
     * @return list<array<string, mixed>>
     *
     * @throws ConnectionException
     * @throws RequestException
     * @throws UnexpectedValueException
     */
    public function searchDocs(
        string $query = 'laravel',
        ?int $limit = null,
        ?int $page = null,
        ?array $fields = null,
    ): array {
        $payload = $this->search($query, $limit, $page, $fields);

        return array_values(array_filter($payload['docs'], 'is_array'));
    }

    private function shouldRetry(mixed $exception): bool
    {
        if ($exception instanceof ConnectionException) {
            return true;
        }

        if ($exception instanceof RequestException) {
            $status = $exception->response->status();

            if ($status === 429) {
                $retryAfterSeconds = self::parseRetryAfterSeconds($exception->response, 3600);
                $maxHttpSleepSeconds = (int) floor($this->maxRetrySleepMs / 1000);

                // Bila Retry-After melebihi batas tunggu HTTP, gagal cepat agar ditangani
                // oleh backoff/release pada level queue tanpa memblokir proses worker.
                if ($retryAfterSeconds !== null && $retryAfterSeconds > $maxHttpSleepSeconds) {
                    return false;
                }

                return true;
            }

            return $status >= 500;
        }

        return false;
    }

    private function retryDelayMs(int $attempt, mixed $exception): int
    {
        if ($exception instanceof RequestException && $exception->response->status() === 429) {
            $maxSeconds = max(1, (int) ceil($this->maxRetrySleepMs / 1000));
            $retryAfterSeconds = self::parseRetryAfterSeconds($exception->response, $maxSeconds);

            if ($retryAfterSeconds !== null) {
                return min($retryAfterSeconds * 1000, $this->maxRetrySleepMs);
            }
        }

        $delayMs = $this->retrySleepMs * (2 ** max(0, $attempt - 1));

        return min($delayMs, $this->maxRetrySleepMs);
    }
}
