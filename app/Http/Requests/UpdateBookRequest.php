<?php

namespace App\Http\Requests;

use App\Models\Book;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBookRequest extends FormRequest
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
        $routeBook = $this->route('book');
        $bookId = $routeBook instanceof Book ? $routeBook->getKey() : $routeBook;

        // [ASUMSI] Menggunakan 'sometimes' agar mendukung partial update (PATCH) maupun full update (PUT).
        return [
            'external_id' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('books', 'external_id')->ignore($bookId),
            ],
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'author_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            // [ASUMSI] Rentang 0..65535 disesuaikan dengan kolom unsignedSmallInteger.
            'first_publish_year' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:65535'],
            'synced_at' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
