<?php

declare(strict_types=1);

namespace Modules\Settings\Contracts;

enum SettingType
{
    case Int;
    case Bool;
    case String;
    case Enum;
    case Json;
}
