<?php

namespace App\Services\Rules;

use App\Exceptions\BusinessRuleException;
use App\Http\Requests\Admin\StandLayout;
use App\Support\AppDb;
use App\Support\Jakarta;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;

/**
 * Check-in dari QR stan (dulu fungsi check_in). Hanya di hari acara;
 * satu check-in per akun, per stan, per hari (dijaga UNIQUE di database).
 */
final class CheckIns
{
    /**
     * @return array{status: 'new'|'already', business_id: string, business_name: string, stand_code: string}
     */
    public static function checkIn(ConnectionInterface $db, string $standCode, string $token): array
    {
        $uid = AppDb::userId();
        if ($uid === null) {
            throw new BusinessRuleException('Masuk dulu untuk check-in.');
        }
        AppDb::visitorOnly();

        $biz = $db->selectOne(
            'select b.id, b.name, b.stand_code, b.batch
             from businesses b join business_checkin_tokens t on t.business_id = b.id
             where b.stand_code = ? and t.token = ? and b.is_hidden = 0',
            [strtoupper(trim($standCode)), $token],
        );
        if ($biz === null) {
            throw new BusinessRuleException('QR check-in tidak valid.');
        }
        if (! Events::isLiveToday($db)) {
            throw new BusinessRuleException('Check-in hanya bisa dilakukan pada hari acara.');
        }
        // Satu slot dipakai brand berbeda per batch: hanya brand yang batch-nya buka hari ini.
        if (! in_array((int) $biz->batch, [StandLayout::batchForDay(Events::dayToday($db)), StandLayout::BATCH_BOTH], true)) {
            throw new BusinessRuleException('Stan ini tidak buka hari ini. Cek jadwal batch di peta.');
        }
        if (AppDb::businessId() === $biz->id) {
            throw new BusinessRuleException('Tidak bisa check-in di stan sendiri.');
        }

        $status = 'new';
        try {
            $db->insert(
                'insert into checkins (user_id, business_id, checkin_on, created_at) values (?, ?, ?, ?)',
                [$uid, $biz->id, Jakarta::today(), Jakarta::nowUtc()],
            );
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) !== 1062) {
                throw $e;
            }
            $status = 'already';
        }

        return [
            'status' => $status,
            'business_id' => $biz->id,
            'business_name' => $biz->name,
            'stand_code' => $biz->stand_code,
        ];
    }
}
