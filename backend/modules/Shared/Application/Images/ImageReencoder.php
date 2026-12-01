<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Images;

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

    /**
     * Same checks, then JPEG at the given quality, no larger than $maxSide, turned upright first when the source
     * JPEG carries an EXIF orientation (the metadata itself is dropped, GPS included). For photos (VAL-05).
     *
     * @throws InvalidImage With a message safe to show the user.
     */
    public function toJpeg(string $bytes, int $maxSide, int $quality = 85): string;

    /**
     * Same checks, then WebP (alpha kept) no larger than $maxSide, for catalog images (VAL-05, ADR 029 item 9).
     *
     * @throws InvalidImage With a message safe to show the user.
     */
    public function toWebp(string $bytes, int $maxSide, int $quality = 82): string;
}
