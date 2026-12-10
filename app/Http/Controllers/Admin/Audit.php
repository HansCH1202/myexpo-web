<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use App\Support\AppDb;

/**
 * Catatan aksi admin di audit_log (hanya dibaca staf; akun database aplikasi
 * hanya boleh SELECT/INSERT ke tabel ini, jadi log tidak bisa diubah/dihapus).
 *
 * JANGAN pernah memasukkan password (termasuk password sementara), hash,
 * atau token QR ke $detail.
 */
final class Audit
{
    /**
     * @param  array<string, scalar|null>  $detail
     */
    public static function record(User $admin, string $action, string $entity, ?string $entityId, array $detail = []): void
    {
        // asService: hanya kode server yang menulis log (tidak ada jalur dari
        // input pengguna ke actor_id). Pemanggil adalah controller admin yang
        // sudah memastikan peran admin.
        AppDb::asService(fn ($db) => $db->insert(
            'insert into audit_log (actor_id, action, entity, entity_id, detail) values (?, ?, ?, ?, ?)',
            [$admin->getKey(), $action, $entity, $entityId, json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)],
        ));
    }
}
