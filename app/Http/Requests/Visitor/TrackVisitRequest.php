<?php

namespace App\Http\Requests\Visitor;

use App\Services\Rules\Visits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Kunjungan profil / tombol Bagikan. Tamu boleh (hanya menambah hitungan anonim). */
class TrackVisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $sources = $this->routeIs('business.share') ? Visits::SHARE_SOURCES : Visits::SOURCES;

        return [
            'source' => [$this->routeIs('business.share') ? 'required' : 'nullable', 'string', Rule::in($sources)],
        ];
    }
}
