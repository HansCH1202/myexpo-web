<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Upload gambar yang aman (logo, banner, foto produk, gambar postingan).
 *
 * Lapisan pengaman:
 *  1. Form Request memakai Images::rules(): hanya jpg/png/webp, maks 5 MB.
 *  2. store() memeriksa ISI file (bukan nama/ekstensi): getimagesize harus
 *     mengenali gambar jpg/png/webp, ukurannya wajar (maks 6000 px per sisi).
 *  3. Gambar di-decode lalu disimpan ulang oleh GD. Data selain piksel (mis.
 *     kode PHP yang disisipkan, metadata EXIF/lokasi) ikut terbuang.
 *  4. Nama file acak, ekstensi ditentukan server, disimpan di disk `public`
 *     di folder milik bisnis itu: media/<business_id>/<jenis>-<acak>.<ext>.
 *
 * Kolom database (*_path) hanya berisi path relatif; pakai Images::url() untuk
 * mengubahnya jadi URL di props Inertia. Area lain boleh memakai url().
 */
final class Images
{
    public const MAX_KB = 5120;

    private const MAX_SIDE = 6000;

    /** Sisi terpanjang hasil simpan (gambar besar diperkecil supaya ringan). */
    private const OUTPUT_SIDE = 1600;

    private const DISK = 'public';

    /**
     * Aturan validasi standar untuk satu field upload gambar.
     *
     * @return list<string>
     */
    public static function rules(): array
    {
        return ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::MAX_KB];
    }

    /**
     * Simpan gambar milik satu bisnis. $kind hanya label nama file (logo, banner, produk, post).
     * Mengembalikan path relatif untuk disimpan di kolom *_path.
     */
    public static function store(UploadedFile $file, string $businessId, string $kind): string
    {
        if (! Str::isUuid($businessId) || ! preg_match('/^[a-z]{2,12}$/', $kind)) {
            throw new BusinessRuleException('Gambar tidak bisa disimpan.');
        }

        $image = self::decode($file);
        $isPng = imagecolortransparent($image) >= 0 || self::hasAlpha($file);
        $image = self::shrink($image);

        $ext = $isPng ? 'png' : 'jpg';
        ob_start();
        $ok = $isPng ? imagepng($image, null, 6) : imagejpeg($image, null, 82);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);
        if (! $ok || $bytes === '') {
            throw new BusinessRuleException('Gambar tidak bisa disimpan. Coba file lain.');
        }

        $path = "media/{$businessId}/{$kind}-".Str::random(24).".{$ext}";
        Storage::disk(self::DISK)->put($path, $bytes);

        return $path;
    }

    /**
     * Hapus file lama milik bisnis itu (dipanggil setelah path baru tersimpan).
     * Path di luar folder bisnis tidak disentuh.
     */
    public static function delete(?string $path, string $businessId): void
    {
        if ($path && str_starts_with($path, "media/{$businessId}/") && ! str_contains($path, '..')) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    /** Path relatif (kolom *_path) -> URL publik, atau null. */
    public static function url(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }
        // Data lama/seed yang sudah berupa URL lengkap dibiarkan.
        if (preg_match('#^https?://#', $path)) {
            return $path;
        }

        return '/storage/'.ltrim($path, '/');
    }

    private static function decode(UploadedFile $file): GdImage
    {
        $tmp = $file->getRealPath();
        $info = $tmp ? @getimagesize($tmp) : false;
        $allowed = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];
        if ($info === false || ! in_array($info[2], $allowed, true)) {
            throw new BusinessRuleException('File harus berupa gambar JPG, PNG, atau WebP.');
        }
        if ($info[0] < 1 || $info[1] < 1 || $info[0] > self::MAX_SIDE || $info[1] > self::MAX_SIDE) {
            throw new BusinessRuleException('Ukuran gambar terlalu besar (maks. 6000 px per sisi).');
        }

        $image = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($tmp),
            IMAGETYPE_PNG => @imagecreatefrompng($tmp),
            default => @imagecreatefromwebp($tmp),
        };
        if (! $image instanceof GdImage) {
            throw new BusinessRuleException('Gambar tidak bisa dibaca. Coba file lain.');
        }

        return $image;
    }

    private static function hasAlpha(UploadedFile $file): bool
    {
        $info = @getimagesize((string) $file->getRealPath());

        return $info !== false && in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_WEBP], true);
    }

    private static function shrink(GdImage $image): GdImage
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $k = min(1, self::OUTPUT_SIDE / max($w, $h));
        $nw = max(1, (int) round($w * $k));
        $nh = max(1, (int) round($h * $k));

        // Selalu salin ke kanvas baru (truecolor) supaya hanya piksel yang tersisa.
        $out = imagecreatetruecolor($nw, $nh);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 255, 255, 255, 127));
        imagecopyresampled($out, $image, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($image);

        return $out;
    }
}
