<?php

declare(strict_types=1);

/*
| Identity routes, mounted under /api/v1 with the api.v1 middleware group. Split per area so that each part
| has one owner (spec 05 plan, wave 2).
*/
foreach (['auth', 'account', 'users'] as $area) {
    require __DIR__.'/Routes/'.$area.'.php';
}
