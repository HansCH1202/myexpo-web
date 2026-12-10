<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\StandLayout;
use App\Models\User;
use App\Services\Usernames;
use App\Support\AppDb;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Impor akun brand (bisnis + akun penjual) dari CSV panitia. SEMUA ATAU TIDAK SAMA SEKALI:
 * setiap baris dirapikan + dicek dulu; bila ada satu baris ditolak, tidak ada yang disimpan.
 *
 * Kolom wajib: no, nama_brand, username, password_awal, batch, stand, kategori, wajib_ganti_password.
 * Kolom lain (kelas, tipe) dibaca tapi tidak disimpan (belum ada kolomnya di skema).
 * Password hanya disimpan sebagai hash (lewat Accounts::create) dan tidak pernah dicetak.
 *
 * Pemanggil WAJIB admin (dicek di sini juga).
 */
final class BrandImporter
{
    public const REQUIRED = ['no', 'nama_brand', 'username', 'password_awal', 'batch', 'stand', 'kategori', 'wajib_ganti_password'];

    /**
     * Baca + periksa CSV tanpa menyimpan apa pun.
     *
     * @return array{rows: list<array{no: string, name: string, username: string, password: string, batch: int, stand: string, category_id: int}>, rejected: list<array{no: string, name: string, reason: string}>}
     */
    public static function check(string $path): array
    {
        $records = self::read($path);
        $categories = [];
        // asService: kategori adalah data publik; perintah ini khusus admin (dicek di import()/ImportBrands).
        foreach (AppDb::asService(fn ($db) => $db->select('select id, name from categories')) as $c) {
            $categories[mb_strtolower($c->name)] = (int) $c->id;
        }

        $rows = [];
        $rejected = [];
        $seenKeys = [];
        $seenSkeletons = [];
        $seenStands = [];
        foreach ($records as $r) {
            $no = trim($r['no']);
            $name = Usernames::normalize($r['nama_brand']);
            $username = Usernames::normalize($r['username']);
            $reasons = [];

            if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
                $reasons[] = 'nama brand harus 2–80 karakter';
            }

            if (! Usernames::validBrand($username)) {
                $reasons[] = 'username: '.Usernames::BRAND_MESSAGE;
            } else {
                $key = Usernames::key($username);
                $skeleton = Usernames::skeleton($username);
                if (isset($seenKeys[$key])) {
                    $reasons[] = "username sama dengan baris {$seenKeys[$key]}";
                } elseif ($skeleton !== null && isset($seenSkeletons[$skeleton])) {
                    $reasons[] = "username terlalu mirip dengan baris {$seenSkeletons[$skeleton]}";
                } elseif (($conflict = Usernames::conflict($username)) !== null) {
                    $reasons[] = mb_strtolower($conflict, 'UTF-8').' (sudah ada di database)';
                }
                $seenKeys[$key] ??= $no;
                if ($skeleton !== null) {
                    $seenSkeletons[$skeleton] ??= $no;
                }
            }

            $password = $r['password_awal'];
            if (strlen($password) < 8 || strlen($password) > 200) {
                $reasons[] = 'password awal harus 8–200 karakter';
            }

            $batch = self::batch($r['batch']);
            if ($batch === null) {
                $reasons[] = 'batch harus 1, 2, atau "1 dan 2"';
            }

            $stand = self::stand($r['stand']);
            if ($stand === null) {
                $reasons[] = 'stan: '.StandLayout::CODE_MESSAGE;
            } elseif ($batch !== null) {
                foreach ($seenStands[$stand] ?? [] as [$otherBatch, $otherNo]) {
                    if (in_array($otherBatch, StandLayout::clashingBatches($batch), true)) {
                        $reasons[] = "stan {$stand} bentrok dengan baris {$otherNo} di batch yang sama";
                        break;
                    }
                }
                $seenStands[$stand][] = [$batch, $no];
                // asService: cek slot terhadap SEMUA bisnis (lintas pemilik), perintah khusus admin.
                $other = AppDb::asService(fn ($db) => StandLayout::takenBy($db, $stand, $batch));
                if ($other !== null) {
                    $reasons[] = "stan {$stand} sudah dipakai {$other} di database";
                }
            }

            $categoryId = $categories[mb_strtolower(trim($r['kategori']))] ?? null;
            if ($categoryId === null) {
                $reasons[] = 'kategori tidak dikenal: '.trim($r['kategori']);
            }

            if (mb_strtolower(trim($r['wajib_ganti_password'])) !== 'ya') {
                $reasons[] = 'wajib_ganti_password harus "ya"';
            }

            if ($reasons !== []) {
                $rejected[] = ['no' => $no, 'name' => $name, 'reason' => implode('; ', $reasons)];

                continue;
            }
            $rows[] = [
                'no' => $no, 'name' => $name, 'username' => $username, 'password' => $password,
                'batch' => $batch, 'stand' => $stand, 'category_id' => $categoryId,
            ];
        }

        return ['rows' => $rows, 'rejected' => $rejected];
    }

    /**
     * Simpan semua baris dalam SATU transaksi. Dipanggil hanya bila check() tanpa penolakan.
     *
     * @param  list<array{no: string, name: string, username: string, password: string, batch: int, stand: string, category_id: int}>  $rows
     */
    public static function import(User $admin, array $rows): int
    {
        if (! $admin->hasRole('admin')) {
            throw new RuntimeException('Hanya admin yang boleh mengimpor akun brand.');
        }

        return AppDb::connection()->transaction(function () use ($admin, $rows) {
            foreach ($rows as $row) {
                try {
                    BusinessRegistrar::register($admin, [
                        'name' => $row['name'],
                        'program_study' => null,
                        'category_id' => $row['category_id'],
                        'stand_code' => $row['stand'],
                        'batch' => $row['batch'],
                        'username' => $row['username'],
                        'password' => $row['password'],
                    ]);
                } catch (ValidationException $e) {
                    // Batalkan SEMUA (transaksi luar), sebutkan barisnya.
                    throw new RuntimeException("Baris {$row['no']} ({$row['name']}): ".collect($e->errors())->flatten()->first(), 0, $e);
                } catch (QueryException $e) {
                    // Pesan asli memuat SQL + nilai (termasuk hash password): jangan dicetak.
                    report($e);
                    throw new RuntimeException("Baris {$row['no']} ({$row['name']}): galat database (kode {$e->getCode()}).");
                }
            }

            return count($rows);
        });
    }

    /** "1" -> 1, "2" -> 2, "1 dan 2" / "3" -> 3 (kedua batch). */
    private static function batch(string $value): ?int
    {
        $v = preg_replace('/\s+/', ' ', mb_strtolower(trim($value)));

        return match ($v) {
            '1' => StandLayout::BATCH_ONE,
            '2' => StandLayout::BATCH_TWO,
            '3', '1 dan 2', '1 & 2', '1,2', '1, 2' => StandLayout::BATCH_BOTH,
            default => null,
        };
    }

    /** Kode stan; sel berisi kode yang sama berulang ("AF2, AF2") dianggap satu kode. */
    private static function stand(string $value): ?string
    {
        $codes = array_values(array_unique(array_filter(array_map(
            fn ($c) => StandLayout::normalize($c),
            explode(',', $value),
        ))));
        if (count($codes) !== 1 || StandLayout::parse($codes[0]) === null) {
            return null;
        }

        return $codes[0];
    }

    /**
     * @return list<array<string, string>>
     */
    private static function read(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException("Berkas tidak bisa dibaca: {$path}");
        }
        $handle = fopen($path, 'r');
        $header = fgetcsv($handle, escape: '');
        if ($header === false) {
            throw new RuntimeException('Berkas CSV kosong.');
        }
        $header = array_map(fn ($h) => mb_strtolower(trim(preg_replace('/^\x{FEFF}/u', '', (string) $h))), $header);
        $missing = array_diff(self::REQUIRED, $header);
        if ($missing !== []) {
            throw new RuntimeException('Kolom wajib tidak ada: '.implode(', ', $missing));
        }

        $records = [];
        while (($cells = fgetcsv($handle, escape: '')) !== false) {
            if ($cells === [null] || implode('', $cells) === '') {
                continue;
            }
            $records[] = array_combine($header, array_map(fn ($c) => (string) $c, array_pad(array_slice($cells, 0, count($header)), count($header), '')));
        }
        fclose($handle);

        return $records;
    }
}
