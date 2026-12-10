<?php

namespace App\Http\Requests\Seller;

use App\Services\Images;

/** Produk katalog. Batas = CHECK tabel products. */
class SaveProductRequest extends SellerRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name', '')),
            'description' => trim((string) $this->input('description', '')),
            'demo_url' => trim((string) $this->input('demo_url', '')) ?: null,
            'is_demo' => $this->boolean('is_demo'),
        ]);
        // Produk demo tidak dijual: harga selalu 0.
        if ($this->boolean('is_demo')) {
            $this->merge(['price' => 0]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price' => ['required', 'integer', 'min:0', 'max:10000000'],
            'is_available' => ['sometimes', 'boolean'],
            'image' => Images::rules(),
            'remove_image' => ['sometimes', 'boolean'],
            'is_demo' => ['sometimes', 'boolean'],
            'demo_url' => ['exclude_unless:is_demo,true', 'required', 'string', 'max:500', 'url:https', 'starts_with:https://'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.min' => 'Nama produk 2–80 karakter.',
            'price.max' => 'Harga harus angka bulat rupiah, maksimal Rp10.000.000.',
            'demo_url.required' => 'Isi link web/app.',
            'demo_url.url' => 'Link harus alamat lengkap yang diawali https://',
            'demo_url.starts_with' => 'Link harus alamat lengkap yang diawali https://',
        ];
    }
}
