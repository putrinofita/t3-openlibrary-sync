<?php

namespace App\Data;

use Carbon\CarbonImmutable;

/**
 * DTO immutable untuk satu record buku hasil pemetaan dari Open Library API
 * agar sesuai dengan `$fillable` dan `$casts` pada `App\Models\Book`.
 */
readonly class OpenLibraryBookData
{
    public function __construct(
        public string $externalId,
        public string $title,
        public ?string $authorName,
        public ?int $firstPublishYear,
        public CarbonImmutable $syncedAt,
    ) {}

    /**
     * Kembalikan array atribut siap pakai untuk mass assignment `Book`.
     *
     * @return array{
     *     external_id: string,
     *     title: string,
     *     author_name: string|null,
     *     first_publish_year: int|null,
     *     synced_at: CarbonImmutable,
     * }
     */
    public function toArray(): array
    {
        return [
            'external_id' => $this->externalId,
            'title' => $this->title,
            'author_name' => $this->authorName,
            'first_publish_year' => $this->firstPublishYear,
            'synced_at' => $this->syncedAt,
        ];
    }
}
