<?php

namespace App\Exceptions;

use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Pelanggaran aturan bisnis yang pesannya aman ditampilkan ke pengguna,
 * mis. "Kuota voucher sudah habis." dari App\Services\Rules\Vouchers.
 *
 * Saat dilempar dari controller:
 *  - request Inertia/biasa -> kembali ke halaman sebelumnya dengan flash `error`
 *    (ditampilkan sebagai toast oleh layout);
 *  - request JSON (useHttp/fetch) -> 422 {"message": "..."}.
 */
final class BusinessRuleException extends RuntimeException
{
    /**
     * Galat database yang berarti "data bentrok dengan aturan" dan aman diberi
     * pesan umum (tanpa detail teknis). Galat lain diteruskan apa adanya.
     */
    public static function fromQueryException(QueryException $e): ?self
    {
        $code = $e->errorInfo[1] ?? null;

        return match ($code) {
            // ER_CHECK_CONSTRAINT_VIOLATED (MySQL) / ER_CONSTRAINT_FAILED (MariaDB)
            3819, 4025 => new self('Data tidak memenuhi aturan. Periksa isian lalu coba lagi.', 0, $e),
            default => null,
        };
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $this->getMessage()], 422);
        }

        return back()->with('error', $this->getMessage());
    }
}
