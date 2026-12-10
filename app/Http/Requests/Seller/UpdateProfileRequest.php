<?php

namespace App\Http\Requests\Seller;

use App\Services\Images;

/**
 * Profil bisnis. Controller hanya menulis kolom profil yang boleh diubah; nama bisnis,
 * prodi, dan stan diatur panitia; Kategori Produk 1 & 2 dipilih penjual. Batas = CHECK di tabel businesses.
 */
class UpdateProfileRequest extends SellerRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'instagram' => self::parseInstagram((string) $this->input('instagram', '')),
            'whatsapp' => self::parseWhatsapp((string) $this->input('whatsapp', '')),
            'tagline' => trim((string) $this->input('tagline', '')),
            'description' => trim((string) $this->input('description', '')),
            'contact_url' => trim((string) $this->input('contact_url', '')) ?: null,
            'category_id' => $this->input('category_id') ?: null,
            'category2_id' => $this->input('category2_id') ?: null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Kosong = Kategori Produk 1 tidak diubah. Kategori Produk 2 opsional.
            'category_id' => ['nullable', 'integer', 'min:1', 'max:32767'],
            'category2_id' => ['nullable', 'integer', 'min:1', 'max:32767'],
            'tagline' => ['nullable', 'string', 'max:140'],
            'description' => ['nullable', 'string', 'max:2000'],
            'contact_url' => ['nullable', 'string', 'max:300', 'url:https,http'],
            'instagram' => ['nullable', 'string', 'regex:/^[A-Za-z0-9._]{1,30}$/'],
            'whatsapp' => ['nullable', 'string', 'regex:/^62[0-9]{8,13}$/'],
            'logo' => Images::rules(),
            'banner' => Images::rules(),
            'remove_logo' => ['sometimes', 'boolean'],
            'remove_banner' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'instagram.regex' => 'Username Instagram hanya huruf, angka, titik, dan garis bawah (maks. 30).',
            'whatsapp.regex' => 'Nomor WhatsApp tidak valid. Contoh: 0812 3456 7890 atau wa.me/6281234567890.',
        ];
    }

    /** "instagram.com/kopisenja.feb", "@kopisenja.feb" -> "kopisenja.feb" (sama dengan lib/social.ts). */
    public static function parseInstagram(string $input): ?string
    {
        $raw = trim($input);
        if ($raw === '') {
            return null;
        }
        if (preg_match('#instagram\.com/([^/?\#\s]+)#i', $raw, $m)) {
            $raw = $m[1];
        }

        return ltrim($raw, '@');
    }

    /** "0812-3456-7890", "+62 812...", "wa.me/62812..." -> "628123456789". */
    public static function parseWhatsapp(string $input): ?string
    {
        $raw = trim($input);
        if ($raw === '') {
            return null;
        }
        if (preg_match('#(?:wa\.me/|phone=)\+?(\d+)#i', $raw, $m)) {
            $raw = $m[1];
        }
        $digits = preg_replace('/\D/', '', $raw);
        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        return $digits;
    }
}
