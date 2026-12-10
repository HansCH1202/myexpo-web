<?php

namespace App\Http\Requests\Seller;

use Illuminate\Validation\Rule;

class UpdateStandStatusRequest extends SellerRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['stand_status' => ['required', Rule::in(['open', 'low', 'out'])]];
    }
}
