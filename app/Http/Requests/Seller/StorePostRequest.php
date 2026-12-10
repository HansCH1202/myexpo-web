<?php

namespace App\Http\Requests\Seller;

use App\Services\Images;

/** Postingan. Kuota 3/hari dijaga Rules\Posts::create (baris bisnis dikunci). */
class StorePostRequest extends SellerRequest
{
    protected function prepareForValidation(): void
    {
        $options = array_values(array_filter(
            array_map(fn ($o) => trim((string) $o), (array) $this->input('poll_options', [])),
            fn ($o) => $o !== '',
        ));
        $this->merge([
            'caption' => trim((string) $this->input('caption', '')),
            'poll_question' => trim((string) $this->input('poll_question', '')) ?: null,
            'poll_options' => $options,
            'product_id' => $this->input('product_id') ?: null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'caption' => ['required', 'string', 'min:1', 'max:500'],
            'image' => Images::rules(),
            'product_id' => ['nullable', 'uuid'],
            'poll_question' => ['nullable', 'string', 'max:140'],
            'poll_options' => ['array', 'max:4', 'required_with:poll_question'],
            'poll_options.*' => ['string', 'max:60'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            if ($this->input('poll_question') && count($this->input('poll_options', [])) < 2) {
                $v->errors()->add('poll_options', 'Polling butuh minimal 2 pilihan.');
            }
        });
    }
}
