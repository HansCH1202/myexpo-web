<?php

namespace App\Http\Controllers\Seller;

use App\Support\AppDb;
use Illuminate\Http\Request;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** QR check-in stan. Token hanya milik bisnis sendiri (disaring `b.id = @app_biz`). */
class QrController extends SellerController
{
    public function show(Request $request): Response
    {
        $data = AppDb::asUser($this->seller($request), function ($db) {
            $b = $db->selectOne('select b.name, b.stand_code, t.token
                from businesses b
                join business_checkin_tokens t on t.business_id = b.id
                where b.id = @app_biz and t.business_id = @app_biz');
            if ($b === null) {
                throw new NotFoundHttpException('Bisnis tidak ditemukan.');
            }

            return [
                'name' => $b->name,
                'standCode' => $b->stand_code,
                'checkinUrl' => $b->stand_code ? url('/c/'.$b->stand_code).'?t='.$b->token : null,
            ];
        });

        return $this->page($request, 'Penjual/Qr', $data);
    }
}
