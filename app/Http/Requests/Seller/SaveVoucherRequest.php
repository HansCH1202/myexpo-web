<?php

namespace App\Http\Requests\Seller;

/**
 * Voucher Drop penjual: hanya potongan rupiah. Batas = CHECK tabel vouchers.
 * Aturan "sudah diklaim = manfaat dikunci" dijaga Rules\Vouchers::guardUpdate.
 */
class SaveVoucherRequest extends SellerRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['title' => trim((string) $this->input('title', ''))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:80'],
            'terms' => ['nullable', 'string', 'max:500'],
            'discount_value' => ['required', 'integer', 'min:1', 'max:10000000'],
            'quota' => ['required', 'integer', 'min:1', 'max:100000'],
            'claim_starts_at' => ['required', 'date'],
            'claim_ends_at' => ['required', 'date', 'after:claim_starts_at'],
            'redeem_until' => ['required', 'date', 'after_or_equal:claim_ends_at'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'claim_ends_at.after' => 'Waktu akhir klaim harus setelah waktu mulai.',
            'redeem_until.after_or_equal' => 'Batas penebusan tidak boleh sebelum klaim berakhir.',
            'quota.min' => 'Kuota minimal 1.',
            'discount_value.min' => 'Isi besar potongan rupiah.',
        ];
    }
}
