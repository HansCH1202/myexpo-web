<?php

namespace App\Http\Requests\Seller;

class ToggleVoucherRequest extends SellerRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['is_active' => ['required', 'boolean']];
    }
}
