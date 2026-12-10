<?php

namespace App\Http\Requests\Seller;

use Illuminate\Foundation\Http\FormRequest;

/** Dasar Form Request penjual: hanya akun penjual yang terhubung ke bisnis. */
abstract class SellerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $profile = $this->user()?->profile();

        return $profile !== null && $profile->role === 'seller' && $profile->businessId !== null;
    }
}
