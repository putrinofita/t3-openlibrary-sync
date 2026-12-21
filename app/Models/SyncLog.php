<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * [ASUMSI] Nama tabel otomatis `sync_logs` sesuai konvensi plural snake_case Eloquent.
 *
 * [ASUMSI] Relasi: tidak ada relasi Eloquent ke Book karena tidak terdapat foreign key
 * maupun tabel pivot antara `books` dan `sync_logs` pada skema yang diminta.
 *
 * [ASUMSI] Konvensi Laravel 13: menggunakan properti `$fillable` dan `$casts`
 * (tetap didukung penuh di Laravel 13.48; alternatif barunya adalah atribut
 * `#[Fillable]` dan method `casts()`).
 *
 * [ASUMSI] Trait `HasFactory` tidak disertakan karena `SyncLogFactory` belum diminta.
 */
class SyncLog extends Model
{
    /**
     * Atribut yang diizinkan untuk mass assignment.
     *
     * @var list<string>
     */
    protected $fillable = [
        'started_at',
        'finished_at',
        'total_fetched',
        'total_inserted',
        'total_updated',
        'error_message',
    ];

    /**
     * Konversi tipe atribut.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'total_fetched' => 'integer',
        'total_inserted' => 'integer',
        'total_updated' => 'integer',
    ];
}
