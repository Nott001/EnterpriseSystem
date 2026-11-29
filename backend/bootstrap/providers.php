<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Providers\ModuleLoader;
use App\Providers\PlatformServiceProvider;

return [
    AppServiceProvider::class,
    ModuleLoader::class,
    PlatformServiceProvider::class,
];
