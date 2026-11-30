<?php

declare(strict_types=1);

/*
| Field-level security (CRY-03).
*/
return [

    // HMAC-SHA256 key for blind indexes (`*_bidx`), separate from APP_KEY. At least 32 bytes; `make setup`
    // generates one. Changing it requires rebuilding every blind index.
    'blind_index_key' => (string) env('BLIND_INDEX_KEY', ''),

];
