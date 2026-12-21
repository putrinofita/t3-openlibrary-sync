<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * [ASUMSI] Relasi: tidak ada relasi Eloquent ke SyncLog karena tabel `books`
 * tidak memiliki foreign key `sync_log_id` maupun tabel pivot pada skema yang diminta.
 * `SyncLog` bertindak sebagai catatan riwayat proses sinkronisasi batch yang independen.
 *
 * [ASUMSI] Konvensi Laravel 13: model bawaan `User` menggunakan atribut `#[Fillable]`
 * dan method `casts()`. Properti `$fillable` dan `$casts` tetap didukung di Laravel 13.48
 * dan digunakan di sini sesuai spesifikasi tugas.
 *
 * [ASUMSI] Trait `HasFactory` tidak disertakan karena `BookFactory` belum diminta.
 */
class Book extends Model
{
    /**
     * Atribut yang diizinkan untuk mass assignment.
     *
     * @var list<string>
     */
    protected $fillable = [
        'external_id',
        'title',
        'author_name',
        'first_publish_year',
        'synced_at',
    ];

    /**
     * Konversi tipe atribut.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'first_publish_year' => 'integer',
        'synced_at' => 'datetime',
    ];
}
