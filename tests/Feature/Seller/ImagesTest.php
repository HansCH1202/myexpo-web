<?php

use App\Exceptions\BusinessRuleException;
use App\Services\Images;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(fn () => Storage::fake('public'));

it('menyimpan gambar asli dengan nama acak di folder bisnis', function () {
    $id = (string) Str::uuid();
    $path = Images::store(UploadedFile::fake()->image('foto saya.png', 40, 30), $id, 'logo');

    expect($path)->toStartWith("media/{$id}/logo-")->not->toContain('foto');
    Storage::disk('public')->assertExists($path);
    expect(Images::url($path))->toBe("/storage/{$path}");
});

it('memperkecil gambar besar dan membuang data selain piksel', function () {
    $id = (string) Str::uuid();
    $path = Images::store(UploadedFile::fake()->image('besar.jpg', 3000, 1500), $id, 'banner');
    [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($path));

    expect([$w, $h])->toBe([1600, 800])->and($path)->toEndWith('.jpg');
});

it('menolak file PHP yang diganti namanya jadi .jpg', function () {
    $fake = UploadedFile::fake()->createWithContent('shell.jpg', '<?php system($_GET["c"]); ?>');

    expect(fn () => Images::store($fake, (string) Str::uuid(), 'logo'))
        ->toThrow(BusinessRuleException::class);
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

it('menolak gambar GIF walau isinya gambar sungguhan', function () {
    $gif = UploadedFile::fake()->image('anim.gif', 10, 10);

    expect(fn () => Images::store($gif, (string) Str::uuid(), 'logo'))->toThrow(BusinessRuleException::class);
});

it('tidak menghapus file di luar folder bisnis', function () {
    Storage::disk('public')->put('media/lain/x.jpg', 'x');
    Images::delete('media/lain/x.jpg', (string) Str::uuid());
    Images::delete('media/'.Str::uuid().'/../lain/x.jpg', (string) Str::uuid());

    Storage::disk('public')->assertExists('media/lain/x.jpg');
});

it('url() mengembalikan null untuk path kosong', function () {
    expect(Images::url(null))->toBeNull()->and(Images::url(''))->toBeNull();
});
