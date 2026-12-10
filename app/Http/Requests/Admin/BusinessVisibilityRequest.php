<?php

namespace App\Http\Requests\Admin;

/** Sembunyikan (wajib alasan) atau tampilkan lagi sebuah bisnis. */
class BusinessVisibilityRequest extends AdminRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'hidden' => ['required', 'boolean'],
            'reason' => ['nullable', 'required_if_accepted:hidden', 'string', 'min:3', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required_if_accepted' => 'Tulis alasan menyembunyikan bisnis.',
            'reason.min' => 'Alasan minimal 3 karakter.',
        ];
    }
}
