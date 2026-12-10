<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Visitor\VisitorData;
use App\Http\Requests\Admin\BusinessVisibilityRequest;
use App\Http\Requests\Admin\StandLayout;
use App\Http\Requests\Admin\StoreBusinessRequest;
use App\Http\Requests\Admin\UpdateBusinessRequest;
use App\Support\AppDb;
use App\Support\Jakarta;
use App\Support\Visibility;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Beranda admin = daftar bisnis + ringkasan (sama seperti versi Next.js).
 *
 * Lihat: admin & koordinator, dibaca lewat AppDb::asUser dengan penyaring
 * Visibility (staf melihat semua, termasuk bisnis tersembunyi).
 * Ubah: HANYA admin (middleware role:admin + AdminRequest/AdminAccess), ditulis
 * lewat AppDb::asService dengan daftar kolom eksplisit (bukan dari input mentah),
 * dan setiap aksi dicatat di audit_log.
 */
class BusinessController extends Controller
{
    public function index(Request $request): Response
    {
        $user = AdminAccess::staff($request);

        [$event, $businesses, $categories, $productCount] = AppDb::asUser($user, fn (ConnectionInterface $db) => [
            $db->selectOne('select name, starts_on, ends_on from events where id = 1'),
            $db->select(
                "select b.id, b.slug, b.name, b.program_study, b.category_id, b.stand_code, b.batch, b.is_hidden,
                    b.logo_path, c.color as category_color,
                    (select count(*) from products p where p.business_id = b.id) as product_count,
                    (select group_concat(pr.username order by pr.username separator ', ') from profiles pr
                       where pr.business_id = b.id) as seller_username,
                    case when b.is_hidden = 1 then (
                       select json_unquote(json_extract(a.detail, '$.reason')) from audit_log a
                       where a.entity = 'business' and a.entity_id = b.id and a.action = 'Sembunyikan bisnis'
                       order by a.created_at desc, a.id desc limit 1) end as hidden_reason
                 from businesses b
                 left join categories c on c.id = b.category_id
                 where ".Visibility::businesses('b').' and '.Visibility::staffOnly().'
                 order by b.stand_code is null, b.batch, length(b.stand_code), b.stand_code, b.name',
            ),
            $db->select('select id, slug, name, color from categories order by sort_order, id'),
            (int) $db->selectOne('select count(*) as n from products where '.Visibility::staffOnly())->n,
        ]);

        return Inertia::render('Admin/Bisnis', [
            'canEdit' => $user->hasRole('admin'),
            'viewerName' => $user->profile()->displayName ?? $user->username,
            'event' => $event ? ['name' => $event->name, 'startsOn' => $event->starts_on, 'endsOn' => $event->ends_on] : null,
            'summary' => [
                'businesses' => count($businesses),
                'hidden' => count(array_filter($businesses, fn ($b) => $b->is_hidden)),
                'products' => $productCount,
            ],
            'businesses' => array_map(fn ($b) => [
                'id' => $b->id,
                'slug' => $b->slug,
                'name' => $b->name,
                'programStudy' => $b->program_study,
                'categoryId' => $b->category_id === null ? null : (int) $b->category_id,
                'standCode' => $b->stand_code,
                'batch' => (int) $b->batch,
                'isHidden' => (bool) $b->is_hidden,
                'hiddenReason' => $b->hidden_reason,
                'productCount' => (int) $b->product_count,
                'sellerUsername' => $b->seller_username,
                'logoUrl' => VisitorData::imageUrl($b->logo_path),
                'color' => $b->category_color ?? 'teal',
            ], $businesses),
            'categories' => array_map(fn ($c) => [
                'id' => (int) $c->id, 'slug' => $c->slug, 'name' => $c->name, 'color' => $c->color,
            ], $categories),
        ]);
    }

    /**
     * Daftarkan bisnis + akun penjual dengan password yang ditentukan admin.
     * Dipanggil lewat useHttp (JSON). Password tidak dikirim balik, tidak disimpan
     * di sesi/flash, dan tidak dicatat di log/audit.
     */
    public function store(StoreBusinessRequest $request): JsonResponse
    {
        $admin = $request->admin();
        $data = $request->validated();

        $error = BusinessRegistrar::categoryError($data['stand_code'], (int) $data['category_id'], BusinessRegistrar::categories($admin));
        if ($error !== null) {
            throw ValidationException::withMessages([str_contains($error, 'Kategori') ? 'category_id' : 'stand_code' => $error]);
        }

        $result = BusinessRegistrar::register($admin, [
            'name' => $data['name'],
            'program_study' => $data['program_study'] ?? null,
            'category_id' => (int) $data['category_id'],
            'stand_code' => $data['stand_code'],
            'batch' => (int) $data['batch'],
            'username' => $data['username'],
            'password' => $data['password'],
        ]);

        return response()
            ->json([
                'name' => $result['name'],
                'standCode' => $result['standCode'],
                'username' => $result['username'],
            ], 201)
            ->header('Cache-Control', 'no-store');
    }

    public function update(UpdateBusinessRequest $request, string $business): RedirectResponse
    {
        $admin = $request->admin();
        $data = $request->validated();

        $error = BusinessRegistrar::categoryError($data['stand_code'], (int) $data['category_id'], BusinessRegistrar::categories($admin));
        if ($error !== null) {
            throw ValidationException::withMessages([str_contains($error, 'Kategori') ? 'category_id' : 'stand_code' => $error]);
        }
        $zone = StandLayout::parse($data['stand_code'])['zone'] ?? null;

        try {
            // asService: kolom name/category_id/stand_code/zone hanya boleh
            // diubah admin (penjual tidak punya jalur ke sini). Peran admin sudah dicek di
            // AdminRequest; hanya kolom di bawah yang ditulis.
            $before = AppDb::asService(function (ConnectionInterface $db) use ($business, $data, $zone) {
                $before = $db->selectOne('select name, program_study, category_id, stand_code, batch from businesses where id = ? for update', [$business]);
                if ($before === null) {
                    abort(404);
                }
                if (($other = StandLayout::takenBy($db, $data['stand_code'], (int) $data['batch'], $business)) !== null) {
                    throw ValidationException::withMessages(['stand_code' => "Stan {$data['stand_code']} sudah dipakai {$other} di batch yang sama."]);
                }
                $db->update(
                    // Kategori Produk 2 dikosongkan bila jadi sama dengan Kategori Produk 1 yang baru.
                    'update businesses set name = ?, category2_id = if(category2_id = ?, null, category2_id),
                        category_id = ?, stand_code = ?, batch = ?, zone = ?, updated_at = ? where id = ?',
                    [$data['name'], (int) $data['category_id'], (int) $data['category_id'],
                        $data['stand_code'], (int) $data['batch'], $zone, Jakarta::nowUtc(), $business],
                );

                return $before;
            });
        } catch (QueryException $e) {
            throw BusinessRegistrar::uniqueViolation($e) ?? $e;
        }

        Audit::record($admin, 'Ubah bisnis', 'business', $business, [
            'name' => $data['name'],
            'stand_code' => $data['stand_code'],
            'old_name' => $before->name,
            'old_stand_code' => $before->stand_code,
            'batch' => (int) $data['batch'],
            'old_batch' => (int) $before->batch,
        ]);

        return back()->with('success', "{$data['name']} disimpan.");
    }

    public function visibility(BusinessVisibilityRequest $request, string $business): RedirectResponse
    {
        $admin = $request->admin();
        $hidden = $request->boolean('hidden');
        $reason = $hidden ? trim((string) $request->validated('reason')) : null;

        // asService: kolom is_hidden hanya boleh diubah admin (peran sudah dicek di
        // BusinessVisibilityRequest). Baris dibaca dulu (FOR UPDATE) supaya bisnis
        // yang tidak ada = 404, dan menyembunyikan yang sudah tersembunyi tetap sah.
        $row = AppDb::asService(function (ConnectionInterface $db) use ($business, $hidden) {
            $row = $db->selectOne('select name, stand_code from businesses where id = ? for update', [$business]);
            if ($row !== null) {
                $db->update(
                    'update businesses set is_hidden = ?, updated_at = ? where id = ?',
                    [(int) $hidden, Jakarta::nowUtc(), $business],
                );
            }

            return $row;
        });
        if ($row === null) {
            abort(404);
        }

        Audit::record($admin, $hidden ? 'Sembunyikan bisnis' : 'Tampilkan bisnis', 'business', $business, array_filter([
            'name' => $row->name,
            'stand_code' => $row->stand_code,
            'reason' => $reason,
        ], fn ($v) => $v !== null));

        return back()->with('success', $hidden ? "{$row->name} disembunyikan." : "{$row->name} ditampilkan lagi.");
    }
}
