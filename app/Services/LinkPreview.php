<?php

namespace App\Services;

use Closure;
use DOMDocument;
use DOMXPath;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Gambar preview (og:image / twitter:image) dari link web produk Demo Apps.
 *
 * Server membuka alamat yang diketik penjual, jadi dijaga dari SSRF (server disuruh membuka
 * alamat internal, mis. database atau layanan cloud metadata):
 *  1. Hanya https, port 443, nama domain (bukan alamat IP), tanpa user:password.
 *  2. Nama domain di-resolve sendiri; SEMUA alamatnya wajib IP publik (bukan privat,
 *     loopback, link-local, atau cadangan). Koneksi dipaku ke IP yang sudah dicek
 *     (CURLOPT_RESOLVE) supaya DNS tidak bisa berganti di tengah jalan (DNS rebinding).
 *  3. Redirect tidak diikuti otomatis; tiap lompatan dicek ulang (maks. 3).
 *  4. Batas waktu pendek dan batas ukuran (HTML 1 MB, gambar 5 MB).
 *  5. Gambar disimpan lewat Images::store: isi dicek dan disimpan ulang oleh GD.
 *
 * Gagal apa pun = tidak ada gambar (null); produk tetap tersimpan.
 */
final class LinkPreview
{
    private const MAX_HTML = 1_000_000;

    private const MAX_REDIRECTS = 3;

    /** @var (Closure(string): list<string>)|null pengganti DNS untuk tes */
    public static ?Closure $resolver = null;

    /** Simpan gambar preview milik bisnis. Mengembalikan path relatif, atau null bila tidak ada. */
    public static function imageFor(string $url, string $businessId): ?string
    {
        $tmp = null;
        try {
            [$html, $finalUrl] = self::fetch($url, self::MAX_HTML, ['text/html', 'application/xhtml+xml']);
            $image = self::imageUrl($html, $finalUrl);
            if ($image === null) {
                return null;
            }
            [$bytes] = self::fetch($image, Images::MAX_KB * 1024, ['image/']);
            $tmp = tempnam(sys_get_temp_dir(), 'mxp');
            file_put_contents($tmp, $bytes);

            return Images::store(new UploadedFile($tmp, 'preview', null, null, true), $businessId, 'demo');
        } catch (\Throwable) {
            return null;
        } finally {
            if ($tmp !== null && is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    /**
     * @param  list<string>  $types  awalan Content-Type yang diterima
     * @return array{0: string, 1: string} isi dan URL akhir (setelah redirect)
     */
    private static function fetch(string $url, int $maxBytes, array $types): array
    {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            [$host, $ip] = self::safeTarget($url);
            $response = Http::withOptions([
                'allow_redirects' => false,
                'connect_timeout' => 3,
                'timeout' => 5,
                // Jangan pernah lewat proxy: proxy me-resolve DNS sendiri sehingga IP yang dipaku tidak berlaku.
                'proxy' => '',
                // Tolak sebelum isi diunduh bila Content-Length melewati batas.
                'on_headers' => function ($response) use ($maxBytes) {
                    if ((int) $response->getHeaderLine('Content-Length') > $maxBytes) {
                        throw new RuntimeException('size');
                    }
                },
                'protocols' => ['https'],
                'curl' => [CURLOPT_RESOLVE => ["{$host}:443:{$ip}"]],
            ])->withUserAgent('MyExpoPreview/1.0')->accept(implode(',', $types).',*/*;q=0.1')->get($url);

            if ($response->redirect()) {
                $url = self::absolute((string) $response->header('Location'), $url)
                    ?? throw new RuntimeException('redirect');

                continue;
            }
            if (! $response->successful()) {
                throw new RuntimeException('status');
            }
            $type = strtolower($response->header('Content-Type'));
            if (! array_filter($types, fn ($t) => str_starts_with($type, $t))) {
                throw new RuntimeException('type');
            }

            $data = $response->body();
            if (strlen($data) > $maxBytes) {
                throw new RuntimeException('size');
            }

            return [$data, $url];
        }

        throw new RuntimeException('redirects');
    }

    /**
     * Cek URL dan kembalikan [host, IP publik yang dipakai].
     *
     * @return array{0: string, 1: string}
     */
    public static function safeTarget(string $url): array
    {
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (
            ($parts['scheme'] ?? '') !== 'https'
            || isset($parts['user']) || isset($parts['pass'])
            || (isset($parts['port']) && (int) $parts['port'] !== 443)
            || $host === ''
            || filter_var($host, FILTER_VALIDATE_IP) !== false
            || ! str_contains($host, '.')
            || filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false
        ) {
            throw new RuntimeException('url');
        }

        $ips = self::$resolver ? (self::$resolver)($host) : (gethostbynamel($host) ?: []);
        if ($ips === []) {
            throw new RuntimeException('dns');
        }
        foreach ($ips as $ip) {
            // GLOBAL_RANGE: tolak semua rentang khusus (privat, loopback, link-local, CGNAT,
            // dokumentasi, benchmark 198.18/15, multicast, dst.).
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE) === false) {
                throw new RuntimeException('private');
            }
        }

        return [$host, $ips[0]];
    }

    /** og:image atau twitter:image (URL absolut https), atau null. */
    public static function imageUrl(string $html, string $base): ?string
    {
        if (trim($html) === '') {
            return null;
        }
        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($doc);
        foreach (['og:image:secure_url', 'og:image', 'twitter:image', 'twitter:image:src'] as $key) {
            $node = $xpath->query("//meta[@property='{$key}' or @name='{$key}']/@content")->item(0);
            if ($node && ($url = self::absolute(trim($node->nodeValue ?? ''), $base))) {
                return $url;
            }
        }

        return null;
    }

    /** Ubah link relatif jadi absolut terhadap $base; hanya hasil https yang diterima. */
    private static function absolute(string $ref, string $base): ?string
    {
        if ($ref === '' || strlen($ref) > 2000) {
            return null;
        }
        $b = parse_url($base);
        $origin = 'https://'.($b['host'] ?? '');
        $url = match (true) {
            str_starts_with($ref, 'https://') => $ref,
            str_starts_with($ref, '//') => 'https:'.$ref,
            str_starts_with($ref, '/') => $origin.$ref,
            preg_match('#^[a-z][a-z0-9+.-]*:#i', $ref) === 1 => null,
            default => $origin.preg_replace('#/[^/]*$#', '/', $b['path'] ?? '/').$ref,
        };

        return $url !== null && str_starts_with($url, 'https://') ? $url : null;
    }
}
