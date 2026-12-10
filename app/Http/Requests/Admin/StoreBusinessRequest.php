<?php

namespace App\Http\Requests\Admin;

use App\Services\Usernames;
use Illuminate\Validation\Rules\Password;

/** Daftarkan bisnis + akun penjual. Batas sama dengan CHECK di tabel businesses & auth.users. */
class StoreBusinessRequest extends AdminRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            // Nama dirapikan sama seperti username (spasi tak terlihat, kutip miring, spasi ganda).
            'name' => Usernames::normalize(mb_substr((string) $this->input('name'), 0, 200)),
            'program_study' => trim((string) $this->input('program_study')) ?: null,
            'stand_code' => StandLayout::normalize($this->input('stand_code')),
            // Username akun brand = nama brand asli; dirapikan dengan fungsi yang sama dengan login.
            'username' => Usernames::normalize(mb_substr((string) $this->input('username'), 0, Usernames::MAX_INPUT)),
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
            'stand_code' => ['required', 'string', 'regex:'.StandLayout::CODE_REGEX, self::standExists()],
            'batch' => ['required', 'integer', 'in:1,2,3'],
            'username' => Usernames::rules(brand: true),
            // Password akun penjual ditentukan admin (aturan sama dengan ganti password).
            'password' => ['required', 'string', 'max:200', Password::min(8)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'stand_code.regex' => StandLayout::CODE_MESSAGE,
            'password.min' => 'Password minimal 8 karakter.',
        ];
    }

    public static function standExists(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (is_string($value) && StandLayout::parse($value) === null) {
                $fail(StandLayout::CODE_MESSAGE);
            }
        };
    }
}
