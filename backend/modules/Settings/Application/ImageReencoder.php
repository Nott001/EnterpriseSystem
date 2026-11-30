<?php

declare(strict_types=1);

namespace Modules\Settings\Application;

/** Turns an uploaded image into a clean PNG (VAL-05). Implemented with GD in Infrastructure. */
interface ImageReencoder
{
    /**
     * Detects the type from the content (never the name or the client's Content-Type), accepts only JPEG, PNG and
     * WebP, and re-encodes to PNG no larger than $maxSide on either side, keeping the aspect ratio. Re-encoding
     * drops EXIF/GPS metadata and anything appended to the file.
     *
     * @throws InvalidImage With a message safe to show the user.
     */
    public function toPng(string $bytes, int $maxSide): string;
}
