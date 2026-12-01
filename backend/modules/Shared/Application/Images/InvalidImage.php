<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Images;

/** The upload is not an image we accept. The message is safe to show the user. */
final class InvalidImage extends \RuntimeException {}
