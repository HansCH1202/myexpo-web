<?php

namespace App\Http\Requests\Seller;

use Illuminate\Validation\Rule;

/**
 * Transaksi kasir. Browser hanya mengirim id produk + jumlah + kode voucher, dan (bila
 * paket bundling) harga paket yang ditetapkan penjual. Harga satuan dan potongan tidak diterima
 * dari browser: Rules\Cashier::record() mengambil harga dari katalog, memeriksa harga paket
 * (lebih murah dari harga katalog, tanpa voucher), dan menghitung potongan di server.
 */
class RecordSaleRequest extends SellerRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required', 'uuid'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'payment_method' => ['required', Rule::in(['cash', 'qris', 'transfer'])],
            'voucher_codes' => ['nullable', 'array', 'max:2'],
            'voucher_codes.*' => ['string', 'max:20'],
            'bundle_price' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            // Rekap hari jualan sebelumnya; diperiksa lagi di Cashier::record.
            'sold_on' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'items.required' => 'Keranjang masih kosong.',
            'items.min' => 'Keranjang masih kosong.',
            'voucher_codes.max' => 'Maksimal 2 voucher per transaksi.',
            'bundle_price.min' => 'Isi harga paket.',
            'bundle_price.integer' => 'Harga paket harus angka.',
            'sold_on.date_format' => 'Tanggal rekap tidak valid.',
        ];
    }
}
