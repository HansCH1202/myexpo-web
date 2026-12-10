<?php

namespace App\Models;

use RuntimeException;

/**
 * Data profil pengguna yang sedang login (bukan model Eloquent: profil hanya
 * dibaca lewat User::profile(), satu baris milik pengguna itu sendiri).
 */
final readonly class Profile
{
    public const ROLES = ['visitor', 'seller', 'admin', 'coordinator'];

    public function __construct(
        public string $id,
        public string $username,
        public ?string $displayName,
        public string $role,
        public ?string $businessId,
    ) {}

    public static function fromRow(?object $row): self
    {
        if ($row === null) {
            throw new RuntimeException('Profil pengguna tidak ditemukan.');
        }

        return new self($row->id, $row->username, $row->display_name, $row->role, $row->business_id);
    }

    /**
     * Data yang aman dikirim ke browser (lihat HandleInertiaRequests).
     *
     * @return array{id: string, username: string, displayName: ?string, role: string, businessId: ?string}
     */
    public function toClient(): array
    {
        return [
            'id' => $this->id,
            'username' => $this->username,
            'displayName' => $this->displayName,
            'role' => $this->role,
            'businessId' => $this->businessId,
        ];
    }
}
