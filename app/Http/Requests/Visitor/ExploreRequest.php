<?php

namespace App\Http\Requests\Visitor;

use Illuminate\Foundation\Http\FormRequest;

/** Parameter pencarian halaman Jelajahi (boleh untuk tamu). */
class ExploreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:60'],
            'kategori' => ['nullable', 'integer', 'min:1', 'max:32767'],
            'halaman' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ];
    }
}
