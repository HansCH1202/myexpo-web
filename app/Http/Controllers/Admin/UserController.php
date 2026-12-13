<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Visitor\VisitorData;
use App\Models\User;
use App\Support\AppDb;
use App\Support\Jakarta;
use App\Support\Visibility;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Daftar akun PENJUAL dan daftar akun PENGUNJUNG (halaman terpisah, 100 per halaman)
 * + reset password di meja panitia (pengguna tidak punya email). Akun panitia tidak ditampilkan.
 *
 * Lihat: admin & koordinator (Visibility::profiles: staf boleh membaca semua profil).
 * Reset: HANYA admin. Password sementara dikirim sekali lewat respons JSON,
 * tidak disimpan di sesi/log/audit.
 */
class UserController extends Controller
{
    private const PER_PAGE = 100;

    /** Daftar akun penjual (dicari lewat username, nama, nama brand, atau kode stan). */
    public function index(Request $request): Response
    {
        return $this->listing($request, 'seller');
    }

    /** Daftar akun pengunjung (dicari lewat username atau nama tampilan). */
    public function visitors(Request $request): Response
    {
        return $this->listing($request, 'visitor');
    }

    /**
     * Satu halaman (100 akun) dari daftar akun satu peran. Kolom dipilih eksplisit:
     * tanpa hash password, token wishlist, atau data akun lain.
     */
    private function listing(Request $request, string $role): Response
    {
        $viewer = AdminAccess::staff($request);
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 40);
        $like = '%'.addcslashes(mb_strtolower($q), '\\%_').'%';
        $page = max(1, min(10000, (int) $request->query('halaman', 1)));

        $where = Visibility::profiles('p').' and p.role = ? and (? = \'\' or lower(p.username) like ? or lower(coalesce(p.display_name, \'\')) like ?'
            .($role === 'seller' ? ' or lower(coalesce(b.stand_code, \'\')) like ? or lower(coalesce(b.name, \'\')) like ?' : '').')';
        $bindings = $role === 'seller' ? [$role, $q, $like, $like, $like, $like] : [$role, $q, $like, $like];
        $order = $role === 'seller'
            ? 'b.stand_code is null, b.batch, length(b.stand_code), b.stand_code, p.username'
            : 'p.created_at desc, p.username';

        [$total, $counts] = AppDb::asUser($viewer, fn (ConnectionInterface $db) => [
            (int) $db->selectOne('select count(*) as n from profiles p left join businesses b on b.id = p.business_id where '.$where, $bindings)->n,
            $db->select('select role, count(*) as n from profiles where '.Visibility::staffOnly().' group by role'),
        ]);
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($page, $lastPage);

        $rows = AppDb::asUser($viewer, fn (ConnectionInterface $db) => $db->select(
            'select p.id, p.username, p.display_name, p.role, p.created_at, b.stand_code, b.name as business_name,
                b.logo_path, c.color as category_color
             from profiles p
             left join businesses b on b.id = p.business_id
             left join categories c on c.id = b.category_id
             where '.$where.'
             order by '.$order.'
             limit '.self::PER_PAGE.' offset '.(($page - 1) * self::PER_PAGE),
            $bindings,
        ));

        // Status "wajib ganti password" ada di tabel akun (bukan skema public).
        $mustChange = User::query()->whereIn('id', array_column($rows, 'id'))
            ->where('must_change_password', true)->pluck('id')->all();

        return Inertia::render('Admin/Pengguna', [
            'kind' => $role,
            'canEdit' => $viewer->hasRole('admin'),
            'meId' => $viewer->getKey(),
            'query' => $q,
            'pagination' => ['page' => $page, 'lastPage' => $lastPage, 'total' => $total, 'perPage' => self::PER_PAGE],
            'counts' => collect($counts)->mapWithKeys(fn ($c) => [$c->role => (int) $c->n]),
            'users' => array_map(fn ($u) => [
                'id' => $u->id,
                'username' => $u->username,
                'displayName' => $u->display_name,
                'role' => $u->role,
                'standCode' => $u->stand_code,
                'businessName' => $u->business_name,
                'logoUrl' => VisitorData::imageUrl($u->logo_path),
                'color' => $u->category_color ?? 'teal',
                'joinedAt' => Jakarta::iso($u->created_at),
                'mustChangePassword' => in_array($u->id, $mustChange, true),
            ], $rows),
        ]);
    }

    public function resetPassword(Request $request, string $user): JsonResponse
    {
        $admin = AdminAccess::admin($request);

        if ($user === $admin->getKey()) {
            throw ValidationException::withMessages(['user' => 'Ganti password akunmu sendiri dari halaman Akun.']);
        }
        $target = User::query()->find($user);
        if ($target === null) {
            abort(404);
        }

        $password = TemporaryPassword::generate();

        AppDb::connection()->transaction(function () use ($target, $password, $admin) {
            $target->forceFill(['password' => $password, 'must_change_password' => true])->save();

            // Keluarkan akun itu dari semua perangkat yang sedang login.
            AppDb::connection()->table('sessions')->where('user_id', $target->getKey())->delete();

            Audit::record($admin, 'Reset password', 'user', $target->getKey(), ['username' => $target->username]);
        });

        return response()
            ->json(['username' => $target->username, 'password' => $password])
            ->header('Cache-Control', 'no-store');
    }
}
