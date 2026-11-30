<?php

declare(strict_types=1);

namespace Modules\Privacy;

use Modules\Privacy\Contracts\NoticeAcknowledgments;
use Modules\Privacy\Infrastructure\DatabaseNoticeAcknowledgments;
use Modules\Shared\Infrastructure\ModuleServiceProvider as BaseModuleServiceProvider;

final class ModuleServiceProvider extends BaseModuleServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        NoticeAcknowledgments::class => DatabaseNoticeAcknowledgments::class,
    ];
}
