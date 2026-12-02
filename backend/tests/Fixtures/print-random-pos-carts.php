<?php

declare(strict_types=1);
use Tests\Fixtures\RandomPosCarts;

// Prints /shared/fixtures/pos/random-carts.json (see RandomPosCarts). Run from backend/ inside the php container.
require __DIR__.'/../../vendor/autoload.php';

// One case per line keeps the file small and its diffs readable.
$flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;
echo "[\n", implode(",\n", array_map(fn (array $c) => json_encode($c, $flags), RandomPosCarts::cases())), "\n]\n";
