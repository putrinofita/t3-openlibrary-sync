<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreBookRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // [ASUMSI] Belum ada mekanisme autentikasi/otorisasi atau Policy untuk endpoint books.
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
            'external_id' => ['required', 'string', 'max:255', 'unique:books,external_id'],
            'title' => ['required', 'string', 'max:255'],
            'author_name' => ['nullable', 'string', 'max:255'],
            // [ASUMSI] Rentang 0..65535 disesuaikan dengan kolom unsignedSmallInteger.
            'first_publish_year' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'synced_at' => ['nullable', 'date'],
        ];
    }
}
