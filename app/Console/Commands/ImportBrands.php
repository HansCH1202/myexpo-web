<?php

namespace App\Console\Commands;

use App\Http\Controllers\Admin\BrandImporter;
use App\Models\User;
use App\Services\Usernames;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Buat akun brand (bisnis + akun penjual) dari CSV panitia. Semua atau tidak sama sekali.
 * CSV berisi password awal: simpan DI LUAR repo, jangan di-commit. Password tidak pernah dicetak.
 */
#[Signature('myexpo:import-brands {path : Path CSV (di luar repo)} {--admin=admin : Username admin yang tercatat di log} {--dry-run : Hanya periksa, tidak menyimpan} {--force : Wajib di production}')]
#[Description('Impor akun brand dari CSV (semua atau tidak sama sekali)')]
class ImportBrands extends Command
{
    public function handle(): int
    {
        if (app()->environment('production') && ! $this->option('force')) {
            $this->error('Di production tambahkan --force (setelah --dry-run bersih).');

            return self::FAILURE;
        }

        $admin = User::query()->where('username_key', Usernames::key(Usernames::normalize((string) $this->option('admin'))))->first();
        if ($admin === null || ! $admin->hasRole('admin')) {
            $this->error('Akun --admin tidak ditemukan atau bukan admin.');

            return self::FAILURE;
        }

        try {
            ['rows' => $rows, 'rejected' => $rejected] = BrandImporter::check((string) $this->argument('path'));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(count($rows).' baris siap, '.count($rejected).' baris ditolak.');
        if ($rejected !== []) {
            $this->table(['No', 'Brand', 'Alasan'], array_map(fn ($r) => [$r['no'], $r['name'], $r['reason']], $rejected));
            $this->error('Tidak ada yang disimpan. Perbaiki baris di atas lalu jalankan lagi.');

            return self::FAILURE;
        }
        if ($this->option('dry-run')) {
            $this->info('Dry run: tidak ada yang disimpan.');

            return self::SUCCESS;
        }

        try {
            $count = BrandImporter::import($admin, $rows);
        } catch (RuntimeException $e) {
            $this->error('Dibatalkan, tidak ada yang disimpan. '.$e->getMessage());

            return self::FAILURE;
        }
        $this->info("{$count} akun brand dibuat. Semua wajib ganti password saat pertama masuk.");

        return self::SUCCESS;
    }
}
