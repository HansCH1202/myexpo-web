<?php

namespace App\Http\Requests\Seller;

use Illuminate\Validation\Rule;

/** Aksi cepat produk: tandai tersedia/habis, atau geser urutan. */
class UpdateProductFlagsRequest extends SellerRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'is_available' => ['sometimes', 'boolean'],
            'move' => ['sometimes', Rule::in(['up', 'down'])],
        ];
    }
}
