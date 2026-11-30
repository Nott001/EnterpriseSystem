<?php

declare(strict_types=1);

/*
| Password hashing (AUTH-01): Argon2id. Tune memory and time so one hash takes about 250 ms on the
| production instance (spec 13); the defaults suit local development.
*/
return [

    'driver' => 'argon2id',

    'argon' => [
        'memory' => (int) env('ARGON_MEMORY_KIB', 65536),
        'threads' => (int) env('ARGON_THREADS', 1),
        'time' => (int) env('ARGON_TIME', 4),
        'verify' => true,
    ],

    'rehash_on_login' => true,

];
