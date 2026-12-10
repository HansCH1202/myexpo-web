<?php

namespace App\Http\Requests\Seller;

class LookupVoucherRequest extends SellerRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['code' => ['required', 'string', 'max:20']];
    }
}
