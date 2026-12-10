<?php

namespace App\Http\Controllers\Seller;

use App\Http\Requests\Seller\UpdateProfileRequest;
use App\Http\Requests\Seller\UpdateStandStatusRequest;
use App\Services\Images;
use App\Services\Rules\Businesses;
use App\Support\AppDb;
use App\Support\Jakarta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ProfileController extends SellerController
{
    public function edit(Request $request): Response
    {
        $data = AppDb::asUser($this->seller($request), fn ($db) => [
            'business' => self::businessFor($db),
            'categories' => self::categories($db),
            'live' => self::eventLive($db),
            'vouchers' => VoucherController::vouchersFor($db, activeOnly: true),
        ]);

        return $this->page($request, 'Penjual/Profil', $data);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $user = $this->seller($request);
        $businessId = $this->businessId($request);
        $v = $request->validated();

        // Simpan file baru dulu (di folder bisnis sendiri); path lama dihapus setelah DB berhasil.
        $newLogo = $request->file('logo') ? Images::store($request->file('logo'), $businessId, 'logo') : null;
        $newBanner = $request->file('banner') ? Images::store($request->file('banner'), $businessId, 'banner') : null;

        try {
            $old = AppDb::asUser($user, function ($db) use ($v, $request, $newLogo, $newBanner) {
                $old = $db->selectOne('select category_id, logo_path, banner_path from businesses where id = @app_biz for update');
                if ($old === null) {
                    throw new NotFoundHttpException('Bisnis tidak ditemukan.');
                }
                // Kategori Produk diatur admin (terkait denah stan): penjual tidak bisa mengubahnya,
                // isian category_id dari browser diabaikan.
                $category1 = $old->category_id;
                $category2 = $v['category2_id'] ?? null;
                if ($category2 !== null && ! $db->selectOne('select 1 as ok from categories where id = ?', [$category2])) {
                    throw ValidationException::withMessages(['category2_id' => 'Pilih Kategori Produk 2.']);
                }
                if ($category2 !== null && (int) $category2 === (int) $category1) {
                    throw ValidationException::withMessages(['category2_id' => 'Kategori Produk 2 harus berbeda dari Kategori Produk 1.']);
                }
                $logo = $newLogo ?? ($request->boolean('remove_logo') ? null : $old->logo_path);
                $banner = $newBanner ?? ($request->boolean('remove_banner') ? null : $old->banner_path);

                // Daftar kolom tetap: nama, slug, kode stan, is_hidden, dll. hanya diubah admin.
                $db->update(
                    'update businesses set category_id = ?, category2_id = ?, tagline = ?, description = ?, contact_url = ?,
                        instagram = ?, whatsapp = ?, logo_path = ?, banner_path = ?, updated_at = ?
                     where id = @app_biz',
                    [$category1, $category2, $v['tagline'] ?: null, $v['description'] ?: null, $v['contact_url'] ?? null,
                        $v['instagram'] ?? null, $v['whatsapp'] ?? null, $logo, $banner, Jakarta::nowUtc()],
                );

                return ['logo' => $logo === $old->logo_path ? null : $old->logo_path,
                    'banner' => $banner === $old->banner_path ? null : $old->banner_path];
            });
        } catch (\Throwable $e) {
            Images::delete($newLogo, $businessId);
            Images::delete($newBanner, $businessId);
            throw $e;
        }

        Images::delete($old['logo'], $businessId);
        Images::delete($old['banner'], $businessId);

        return back()->with('success', 'Profil disimpan');
    }

    public function updateStatus(UpdateStandStatusRequest $request): RedirectResponse
    {
        // Selalu bisnis sendiri (AppDb::businessId() dari profil di server, bukan dari browser).
        AppDb::asUser($this->seller($request), fn ($db) => Businesses::setStandStatus(
            $db,
            (string) AppDb::businessId(),
            $request->validated('stand_status'),
        ));

        $label = ['open' => 'Buka', 'low' => 'Terbatas', 'out' => 'Habis'][$request->validated('stand_status')];

        return back()->with('success', "Status stan: {$label}");
    }
}
