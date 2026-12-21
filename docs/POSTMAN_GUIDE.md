# Panduan Postman & Simulasi Lokal — T3 OpenLibrary Sync

Koleksi Postman siap import tersedia di [postman_T3.json](postman_T3.json).

---

## 1. Daftar Seluruh Rute API (`routes/api.php`)

Seluruh rute menggunakan middleware `api` dan prefix `/api`:

| Method | URI | Nama Rute | Controller / Action | Status HTTP Umum |
| :--- | :--- | :--- | :--- | :--- |
| `GET\|HEAD` | `/api/books` | `books.index` | `BookController@index` | `200` (paginator, `per_page` 1–100) |
| `POST` | `/api/books` | `books.store` | `BookController@store` | `201`, `422` (validasi / duplikat `external_id`) |
| `GET\|HEAD` | `/api/books/{book}` | `books.show` | `BookController@show` | `200`, `404` |
| `PUT\|PATCH` | `/api/books/{book}` | `books.update` | `BookController@update` | `200`, `404`, `422` |
| `DELETE` | `/api/books/{book}` | `books.destroy` | `BookController@destroy` | `204`, `404` |
| `POST` | `/api/sync` | `sync.store` | `SyncController@store` | `202` (asinkron via queue), `422`, `500` |
| `GET\|HEAD` | `/api/sync-logs` | `sync-logs.index` | `SyncLogController@index` | `200` (paginator, terbaru dulu) |
| `GET\|HEAD` | `/api/sync-logs/{sync_log}` | `sync-logs.show` | `SyncLogController@show` | `200`, `404` |

Respons error `api/*` sudah disanitasi di `bootstrap/app.php` agar tidak membocorkan `trace`, `file`, `line`, `exception`, maupun nama class model internal meskipun `APP_DEBUG=true`.

---

## 2. Import ke Postman & Persiapan Lokal

1. Buka Postman → **Import** → pilih file `docs/postman_T3.json`.
2. Pastikan variabel koleksi sudah terisi (default):
   - `base_url`: `http://127.0.0.1:8000`
   - `external_id`: `/works/OL999999W`
   - `book_id`: otomatis diperbarui dari `POST /api/books`
   - `sync_log_id`: otomatis diperbarui dari `GET /api/sync-logs`
3. Jalankan migrasi dan server lokal (PowerShell):
   ```powershell
   php artisan migrate
   php artisan serve
   ```
4. Untuk memproses job dari `POST /api/sync`, jalankan queue worker di terminal terpisah:
   ```powershell
   php artisan queue:work --tries=3
   ```
   > `[ASUMSI]` Proyek memakai `QUEUE_CONNECTION=database` dengan `retry_after = 90` detik (default `config/queue.php`).

---

## 3. Cakupan Skenario di Koleksi Postman

1. **`1. Books CRUD (Normal)`**: `POST` (`201`), `GET` list (`200`), `GET` detail (`200`), `PATCH` mempertahankan `external_id` sendiri (`200`), `PUT` (`200`), `GET` ID tidak ada (`404` tanpa stack trace), `DELETE` (`204`).
2. **`2. Books - Duplicate external_id & Validation`**: membuat buku seed (`201`), lalu mengirim `external_id` sama (`422` + `errors.external_id`), tahun `70000` (`422` + `errors.first_publish_year`), dan cleanup (`204`).
3. **`3. Sync Trigger`**: `POST /api/sync` tanpa `q` (default `laravel`, `202`), dengan `q: "  php  "` (di-trim ke `php`, `202`), `q` berupa array (`422`), dan `q` >100 karakter (`422`).
4. **`4. Sync Logs (Read-Only)`**: `GET /api/sync-logs` (`200`), `GET /api/sync-logs/{sync_log}` (`200`), `GET /api/sync-logs/999999` (`404` tanpa stack trace), `POST /api/sync-logs` (`405` tanpa stack trace).
5. **`5. Verify After Local Simulation (LWW, 429, Timeout)`**: memeriksa hasil akhir `books` dan `sync_logs` melalui API setelah simulasi lokal di bawah dijalankan.

---

## 4. Cara Simulasi Lokal (Konflik `synced_at`, Duplikasi Batch, HTTP 429, dan Timeout)

Endpoint `POST /api/sync` hanya menerima parameter opsional `q` dan tidak menyediakan backdoor untuk menyuntikkan error/timestamp. Simulasikan keempat skenario berikut langsung memakai `OpenLibraryClient`, `OpenLibrarySyncService`, dan `SyncBooksJob` tanpa mengubah `.env` atau `config/queue.php`:

### A. Duplikasi `external_id` & Konflik `synced_at` (Last-Write-Wins)

Jalankan di PowerShell (akan menulis ke database lokal aktif sehingga langsung terlihat di Postman folder 5):

```powershell
php artisan tinker --execute='
use Illuminate\Support\Facades\Http;
use App\Models\Book;
use App\Services\OpenLibrary\{OpenLibraryClient, OpenLibraryBookMapper, OpenLibrarySyncService};

$mapper = new OpenLibraryBookMapper();

Http::fake([
    "https://sim-a.test/*" => Http::response(["docs" => [
        ["work_key" => "/works/OL_LWW_1", "title" => "First In Batch"],
        ["work_key" => "/works/OL_LWW_1", "title" => "Second In Batch (T=10:00)"],
    ]], 200),
    "https://sim-old.test/*" => Http::response(["docs" => [
        ["work_key" => "/works/OL_LWW_1", "title" => "Stale Update (T=09:00)"],
    ]], 200),
    "https://sim-new.test/*" => Http::response(["docs" => [
        ["work_key" => "/works/OL_LWW_1", "title" => "Fresh Update (T=11:00)"],
    ]], 200),
]);

$log1 = (new OpenLibrarySyncService(new OpenLibraryClient("https://sim-a.test"), $mapper))->sync(syncedAt: "2026-12-21T10:00:00Z");
$log2 = (new OpenLibrarySyncService(new OpenLibraryClient("https://sim-old.test"), $mapper))->sync(syncedAt: "2026-12-21T09:00:00Z");
$log3 = (new OpenLibrarySyncService(new OpenLibraryClient("https://sim-new.test"), $mapper))->sync(syncedAt: "2026-12-21T11:00:00Z");

dump([
    "batch_dedup" => $log1->only(["total_fetched", "total_inserted", "total_updated"]),
    "older_lost"  => $log2->only(["total_fetched", "total_inserted", "total_updated"]),
    "newer_won"   => $log3->only(["total_fetched", "total_inserted", "total_updated"]),
    "final_title" => Book::where("external_id", "/works/OL_LWW_1")->value("title"),
]);
'
```

Ekspektasi:
- `batch_dedup`: `total_fetched=2, total_inserted=1, total_updated=0`.
- `older_lost`: `total_fetched=1, total_inserted=0, total_updated=0` (data lama diabaikan).
- `newer_won`: `total_fetched=1, total_inserted=0, total_updated=1`.
- `final_title`: `"Fresh Update (T=11:00)"`.

### B. Simulasi HTTP `429` (`Retry-After`) & Logging `error_message`

```powershell
php artisan tinker --execute='
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use App\Models\SyncLog;
use App\Services\OpenLibrary\{OpenLibraryClient, OpenLibraryBookMapper, OpenLibrarySyncService};

Sleep::fake();
Http::fake([
    "https://sim-429.test/*" => Http::response(["error" => "Too Many Requests"], 429, ["Retry-After" => "5"]),
]);

try {
    (new OpenLibrarySyncService(new OpenLibraryClient("https://sim-429.test", retryTimes: 2, retrySleepMs: 200), new OpenLibraryBookMapper()))->sync();
} catch (Throwable $e) {
    dump(SyncLog::latest("id")->first()->only(["id", "started_at", "finished_at", "total_inserted", "total_updated", "error_message"]));
}
'
```

Ekspektasi:
- Client melakukan retry sesuai `Retry-After: 5` (5 detik).
- Setelah retry habis, `sync_logs` menyimpan `finished_at` non-null, `total_inserted=0`, `total_updated=0`, dan `error_message` berisi `Open Library rate limit (HTTP 429)...`.
- Buka Postman → `Verify Latest Sync Logs After 429 / Timeout (200)` untuk memastikan `sync_logs` terbaca via API tanpa kebocoran stack trace.

### C. Simulasi Timeout (`ConnectionException`)

```powershell
php artisan tinker --execute='
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use App\Models\SyncLog;
use App\Services\OpenLibrary\{OpenLibraryClient, OpenLibraryBookMapper, OpenLibrarySyncService};

Sleep::fake();
Http::fake([
    "https://sim-timeout.test/*" => fn () => throw new ConnectionException("cURL error 28: Operation timed out"),
]);

try {
    (new OpenLibrarySyncService(new OpenLibraryClient("https://sim-timeout.test", timeoutSeconds: 1, retryTimes: 2, retrySleepMs: 200), new OpenLibraryBookMapper()))->sync();
} catch (ConnectionException $e) {
    dump(SyncLog::latest("id")->first()->only(["id", "started_at", "finished_at", "total_inserted", "total_updated", "error_message"]));
}
'
```

Ekspektasi:
- Client melakukan retry eksponensial (`200ms`, `400ms`).
- `sync_logs.error_message` berisi `Timeout atau gagal terhubung ke Open Library...`.
- Pada eksekusi via `SyncBooksJob`, exception di-rethrow sehingga queue melakukan retry sesuai `$tries = 3` dan `backoff() = [10, 30, 60]`.

### D. Alternatif Mock Server HTTP Nyata (Opsional)

Jika ingin menguji socket HTTP nyata tanpa `Http::fake()`, buat skrip stub sementara di luar repo (misalnya di `$env:TEMP\mock_ol.php`) lalu jalankan PHP built-in server:

```powershell
# Contoh stub HTTP 429 dengan Retry-After: 2
Set-Content "$env:TEMP\mock_ol.php" '<?php http_response_code(429); header("Content-Type: application/json"); header("Retry-After: 2"); echo json_encode(["error" => "rate limited"]);'
php -S 127.0.0.1:9001 "$env:TEMP\mock_ol.php"
```

Lalu arahkan `new OpenLibraryClient('http://127.0.0.1:9001', timeoutSeconds: 1)` dari `tinker`. Untuk simulasi timeout nyata, ganti isi `$env:TEMP\mock_ol.php` menjadi `<?php sleep(3);`. Hapus file sementara tersebut setelah selesai pengujian.
