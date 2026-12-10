<?php

namespace App\Http\Requests\Admin;

use App\Services\Usernames;

/** Ubah data dasar bisnis (nama, prodi, kategori, kode stan). Profil lain diisi penjual. */
class UpdateBusinessRequest extends AdminRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => Usernames::normalize(mb_substr((string) $this->input('name'), 0, 200)),
            'program_study' => trim((string) $this->input('program_study')) ?: null,
            'stand_code' => StandLayout::normalize($this->input('stand_code')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'program_study' => ['nullable', 'string', 'max:60'],
            'category_id' => ['required', 'integer', 'min:1'],
            'stand_code' => ['required', 'string', 'regex:'.StandLayout::CODE_REGEX, StoreBusinessRequest::standExists()],
            'batch' => ['required', 'integer', 'in:1,2,3'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['stand_code.regex' => StandLayout::CODE_MESSAGE];
    }
}
