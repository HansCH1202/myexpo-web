<?php

use App\Models\User;
use App\Support\AppDb;

/** Baca satu baris bisnis milik penjual (disaring @app_biz penjual itu sendiri). */
function sellerBusiness(User $seller): object
{
    return AppDb::asUser($seller, fn ($db) => $db->selectOne(
        'select * from businesses where id = @app_biz',
    ));
}

/** Produk pertama milik penjual. */
function sellerProduct(User $seller): object
{
    return AppDb::asUser($seller, fn ($db) => $db->selectOne(
        'select * from products where business_id = @app_biz order by sort_order limit 1',
    ));
}
