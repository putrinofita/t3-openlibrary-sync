<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class TriggerSyncRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // [ASUMSI] Belum ada mekanisme autentikasi/otorisasi atau Policy untuk endpoint sync.
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // [ASUMSI] Parameter `q` opsional, maksimal 100 karakter, default "laravel".
            // String kosong dikonversi ke null oleh middleware default Laravel (ConvertEmptyStringsToNull).
            'q' => ['sometimes', 'nullable', 'string', 'min:1', 'max:100'],
        ];
    }

    /**
     * Ambil kata kunci pencarian ter-trim dengan fallback default "laravel".
     */
    public function searchQuery(): string
    {
        $query = $this->validated('q');

        if (! is_string($query)) {
            return 'laravel';
        }

        $trimmed = trim($query);

        return $trimmed === '' ? 'laravel' : $trimmed;
    }
}
