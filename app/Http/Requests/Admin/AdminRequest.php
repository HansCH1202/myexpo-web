<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Dasar semua Form Request aksi UBAH di area admin.
 *
 * Route sudah memakai middleware `role:admin`, tapi izin dicek ulang di sini
 * (berlapis): koordinator (dosen) hanya boleh melihat, penjual/pengunjung/tamu
 * tidak boleh sama sekali.
 */
abstract class AdminRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasRole('admin');
    }

    public function admin(): User
    {
        /** @var User */
        return $this->user();
    }
}
