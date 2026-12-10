<?php

use App\Http\Controllers\Admin\BrandImporter;
use App\Models\User;
use App\Support\AppDb;
use Illuminate\Support\Facades\Hash;

/** Password uji (bukan password asli acara). */
const IMPORT_PASSWORD = 'password-impor-uji';

/** Tulis CSV uji ke folder sementara (di luar repo), dengan BOM seperti ekspor spreadsheet. */
function brandCsv(array $rows): string
{
    $path = tempnam(sys_get_temp_dir(), 'brand').'.csv';
    $h = fopen($path, 'w');
    fwrite($h, "\u{FEFF}");
    fputcsv($h, ['no', 'nama_brand', 'username', 'password_awal', 'batch', 'stand', 'kelas', 'tipe', 'kategori', 'wajib_ganti_password'], escape: '');
    foreach ($rows as $i => $r) {
        fputcsv($h, [
            $r['no'] ?? $i + 1, $r['name'], $r['username'] ?? $r['name'], $r['password'] ?? IMPORT_PASSWORD,
            $r['batch'] ?? '2', $r['stand'], 'MCS-01', 'Revenue', $r['kategori'] ?? 'Makanan', $r['wajib'] ?? 'ya',
        ], escape: '');
    }
    fclose($h);

    return $path;
}

function goodRows(): array
{
    return [
        ['name' => 'Nourish & Nosh', 'stand' => 'B1'],
        ['name' => "Dak\u{2019} N Chick", 'stand' => 'B2', 'kategori' => 'minuman'],
        ['name' => "ChocoNourish.id\u{00A0}", 'stand' => 'D1', 'kategori' => 'Demo Apps'],
        ['name' => 'MyExpo', 'stand' => 'AF2, AF2', 'batch' => '1 dan 2', 'kategori' => 'Demo Apps'],
    ];
}

function countUsers(): int
{
    return (int) AppDb::asService(fn ($db) => $db->selectOne('select count(*) as n from users'))->n;
}

it('mengimpor semua brand: bisnis + akun penjual, password hanya hash, wajib ganti password', function () {
    $before = countUsers();

    $this->artisan('myexpo:import-brands', ['path' => brandCsv(goodRows())])
        ->expectsOutputToContain('4 akun brand dibuat')
        ->doesntExpectOutputToContain(IMPORT_PASSWORD)
        ->assertSuccessful();

    expect(countUsers())->toBe($before + 4);
    $user = User::query()->where('username', "Dak' N Chick")->firstOrFail();
    $raw = AppDb::asService(fn ($db) => $db->selectOne('select password from users where id = ?', [$user->id]))->password;
    expect($raw)->not->toBe(IMPORT_PASSWORD)
        ->and(Hash::check(IMPORT_PASSWORD, $raw))->toBeTrue()
        ->and($user->must_change_password)->toBeTrue()
        ->and($user->profile()->role)->toBe('seller');

    $biz = AppDb::asService(fn ($db) => $db->selectOne(
        "select b.stand_code, b.batch, c.name as category from businesses b join categories c on c.id = b.category_id where b.name = 'MyExpo'",
    ));
    expect($biz->stand_code)->toBe('AF2')->and((int) $biz->batch)->toBe(3)->and($biz->category)->toBe('Demo Apps');
    expect(User::query()->where('username', 'ChocoNourish.id')->exists())->toBeTrue();
});

it('semua atau tidak sama sekali: satu baris salah = tidak ada yang disimpan', function (array $bad, string $reason) {
    $before = countUsers();

    $this->artisan('myexpo:import-brands', ['path' => brandCsv([...goodRows(), $bad])])
        ->expectsOutputToContain($reason)
        ->expectsOutputToContain('Tidak ada yang disimpan')
        ->assertFailed();

    expect(countUsers())->toBe($before);
})->with([
    'username dobel' => [['name' => 'nourish  &  nosh', 'stand' => 'D2'], 'username sama dengan baris 1'],
    'username mirip' => [['name' => 'NourishNosh', 'stand' => 'D2'], 'terlalu mirip dengan baris 1'],
    'username tidak sah' => [['name' => '<script>', 'stand' => 'D2'], 'username:'],
    'stan bentrok di file' => [['name' => 'Brand Lain', 'stand' => 'B1'], 'bentrok dengan baris 1'],
    'stan bentrok kedua batch' => [['name' => 'Brand Lain', 'stand' => 'AF2', 'batch' => '1'], 'bentrok dengan baris 4'],
    'stan dua kode' => [['name' => 'Brand Lain', 'stand' => 'D2, E2'], 'stan:'],
    'stan di luar denah' => [['name' => 'Brand Lain', 'stand' => '17A'], 'stan:'],
    'batch aneh' => [['name' => 'Brand Lain', 'stand' => 'D2', 'batch' => '5'], 'batch harus'],
    'kategori aneh' => [['name' => 'Brand Lain', 'stand' => 'D2', 'kategori' => 'Elektronik'], 'kategori tidak dikenal'],
    'password pendek' => [['name' => 'Brand Lain', 'stand' => 'D2', 'password' => 'pendek'], 'password awal'],
    'sudah ada di database' => [['name' => 'KopiSenja', 'stand' => 'D2'], 'sudah ada di database'],
]);

it('dry run hanya memeriksa', function () {
    $before = countUsers();
    $this->artisan('myexpo:import-brands', ['path' => brandCsv(goodRows()), '--dry-run' => true])
        ->expectsOutputToContain('Dry run')
        ->assertSuccessful();
    expect(countUsers())->toBe($before);
});

it('hanya admin yang boleh mengimpor', function (string $who) {
    $before = countUsers();
    $this->artisan('myexpo:import-brands', ['path' => brandCsv(goodRows()), '--admin' => $who])->assertFailed();
    expect(countUsers())->toBe($before)
        ->and(fn () => BrandImporter::import(demoUser($who), BrandImporter::check(brandCsv(goodRows()))['rows']))
        ->toThrow(RuntimeException::class);
})->with(['dosen', 'kopisenja', 'raka']);

it('menolak CSV tanpa kolom wajib', function () {
    $path = tempnam(sys_get_temp_dir(), 'brand').'.csv';
    file_put_contents($path, "no,nama_brand\n1,Satu\n");
    $this->artisan('myexpo:import-brands', ['path' => $path])->expectsOutputToContain('Kolom wajib tidak ada')->assertFailed();
});
