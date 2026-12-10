<?php

namespace App\Http\Requests\Seller;

class CancelSaleRequest extends SellerRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:3', 'max:120']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['reason.min' => 'Tulis alasan pembatalan.', 'reason.required' => 'Tulis alasan pembatalan.'];
    }
}
