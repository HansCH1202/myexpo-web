<?php

namespace App\Http\Requests\Visitor;

use Illuminate\Foundation\Http\FormRequest;

/** Validasi input = pengganti Zod. Batasnya sama dengan CHECK di database. */
class UpdateAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Siapa pun yang login boleh mengubah nama tampilannya SENDIRI.
        // (Yang diubah selalu baris milik sendiri, @app_uid; lihat controller.)
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'display_name' => ['nullable', 'string', 'max:40'],
        ];
    }
}
