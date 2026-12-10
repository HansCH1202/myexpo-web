<?php

namespace App\Services\Rules;

use App\Support\Jakarta;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/** Data acara (satu baris, id = 1). */
final class Events
{
    /** Apakah hari ini (WIB) termasuk hari acara. */
    public static function isLiveToday(ConnectionInterface $db): bool
    {
        $event = $db->selectOne('select starts_on, ends_on from events where id = 1');
        $today = Jakarta::today();

        return $event !== null && $today >= $event->starts_on && $today <= $event->ends_on;
    }

    /** Hari ke-berapa acara hari ini (1 = hari pertama), null bila bukan hari acara. */
    public static function dayToday(ConnectionInterface $db): ?int
    {
        $event = $db->selectOne('select starts_on, ends_on from events where id = 1');
        $today = Jakarta::today();
        if ($event === null || $today < $event->starts_on || $today > $event->ends_on) {
            return null;
        }

        return (int) CarbonImmutable::parse($event->starts_on)->diffInDays(CarbonImmutable::parse($today)) + 1;
    }
}
