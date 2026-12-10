<?php

namespace App\Http\Requests\Visitor;

use Illuminate\Foundation\Http\FormRequest;

/** Filter kategori papan ranking (boleh untuk tamu). */
class RankingRequest extends FormRequest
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
            'kategori' => ['nullable', 'integer', 'min:1', 'max:32767'],
        ];
    }
}
