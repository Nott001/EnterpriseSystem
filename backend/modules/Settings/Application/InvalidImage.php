<?php

declare(strict_types=1);

namespace Modules\Settings\Application;

/** The upload is not an image we accept. The message is safe to show the user. */
final class InvalidImage extends \RuntimeException {}
