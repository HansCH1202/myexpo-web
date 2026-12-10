<?php

namespace App\Http\Controllers\Visitor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Visitor\VotePollRequest;
use App\Support\AppDb;
use App\Support\Jakarta;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\RedirectResponse;

/** Suara polling di postingan (boleh diganti). Hasilnya hanya angka per pilihan (Stats::pollResults). */
class PollController extends Controller
{
    public function __invoke(VotePollRequest $request, string $post): RedirectResponse
    {
        $option = (string) $request->validated('option_id');
        AppDb::asUser($request->user(), function (ConnectionInterface $db) use ($post, $option) {
            $uid = AppDb::userId();
            abort_if($uid === null, 403);
            AppDb::visitorOnly();
            // Postingan harus tampil ke publik (tidak disembunyikan, bisnisnya tidak
            // disembunyikan) dan pilihan harus milik postingan itu. FK komposit
            // poll_votes(option_id, post_id) juga menjaga kecocokan ini.
            $valid = $db->selectOne('select 1 as ok from poll_options o
                join posts p on p.id = o.post_id
                join businesses b on b.id = p.business_id
                where o.id = ? and o.post_id = ? and p.hidden_at is null and p.deleted_at is null and b.is_hidden = 0', [$option, $post]);
            abort_if($valid === null, 404);
            // Satu suara per akun per polling (PRIMARY KEY post_id, user_id). Memilih lagi
            // = mengganti pilihan: baris milik akun ini sendiri yang diperbarui.
            // user_id selalu dari sesi login, bukan dari input.
            $db->insert('insert into poll_votes (post_id, option_id, user_id, created_at) values (?, ?, ?, ?)
                on duplicate key update option_id = ?',
                [$post, $option, $uid, Jakarta::nowUtc(), $option]);
        });

        return back()->with('success', 'Suara tercatat');
    }
}
