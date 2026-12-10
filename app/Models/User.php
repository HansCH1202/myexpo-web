<?php

namespace App\Models;

use App\Support\AppDb;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Akun login (tabel users). Hanya berisi username + hash password.
 * Peran, bisnis, dan nama tampilan ada di tabel profiles dan dibaca lewat
 * profile() (hanya baris milik pengguna ini sendiri).
 *
 * Kolom peran TIDAK bisa diisi lewat model ini (lihat $fillable): peran hanya
 * ditentukan server saat akun dibuat (App\Services\Accounts) atau oleh aksi admin.
 *
 * @property string $id
 * @property string $username
 * @property bool $must_change_password
 */
class User extends Authenticatable
{
    use HasUuids;

    protected $connection = AppDb::CONNECTION;

    protected $table = 'users';

    /** @var list<string> */
    protected $fillable = ['username', 'password'];

    /** @var list<string> */
    protected $hidden = ['password', 'raw_app_meta_data', 'raw_user_meta_data', 'email'];

    /** Tidak ada fitur "ingat saya". */
    protected $rememberTokenName = '';

    private ?Profile $profileCache = null;

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'raw_app_meta_data' => 'array',
        ];
    }

    /**
     * Profil (peran, bisnis) pengguna ini: hanya baris miliknya sendiri.
     * Dibaca langsung (bukan lewat AppDb) karena AppDb sendiri membutuhkannya
     * untuk memasang konteks pengguna.
     */
    public function profile(): Profile
    {
        return $this->profileCache ??= Profile::fromRow(AppDb::connection()->selectOne(
            'select id, username, display_name, role, business_id from profiles where id = ?',
            [$this->getKey()],
        ));
    }

    public function forgetProfile(): void
    {
        $this->profileCache = null;
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->profile()->role, $roles, true);
    }
}
