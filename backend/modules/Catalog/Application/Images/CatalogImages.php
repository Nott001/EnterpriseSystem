<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Images;

use Illuminate\Database\Eloquent\Model;
use Modules\Catalog\Application\CatalogAudit;
use Modules\Catalog\Application\CatalogErrors;
use Modules\Catalog\Infrastructure\Persistence\Versioned;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\Images\ImageReencoder;
use Modules\Shared\Application\Images\InvalidImage;
use Modules\Shared\Application\TransactionManager;

/**
 * Product images (WebP 160 and 480 px) and profile logos (WebP 480 px). The upload is decoded and re-encoded, so
 * metadata and anything appended is dropped, and the original is not kept (VAL-05). Old objects are deleted only
 * after the commit; a failed save deletes the new ones.
 */
final readonly class CatalogImages
{
    public const MAX_BYTES = 5_242_880;

    public const PRODUCT_SIZES = [160, 480];

    public const LOGO_SIZES = [480];

    public function __construct(
        private ImageReencoder $images,
        private CatalogImageStorage $storage,
        private TransactionManager $transactions,
        private Versioned $versioned,
        private CatalogAudit $audit,
    ) {}

    /**
     * @param  'image_key'|'logo_key'  $column
     * @param  list<int>  $sizes
     */
    public function replace(Model $owner, string $column, array $sizes, string $bytes, string $field, string $action, string $subject): void
    {
        if (strlen($bytes) > self::MAX_BYTES) {
            throw CatalogErrors::field($field, 'The image must be 5 MB or smaller.', 'UPLOAD_INVALID_IMAGE');
        }
        $renditions = [];
        try {
            foreach ($sizes as $size) {
                $renditions[$size] = $this->images->toWebp($bytes, $size);
            }
        } catch (InvalidImage $e) {
            throw CatalogErrors::field($field, $e->getMessage(), 'UPLOAD_INVALID_IMAGE');
        }

        $key = $this->storage->put($renditions);
        try {
            $this->transactions->run(function () use ($owner, $column, $key, $sizes, $action, $subject): void {
                $row = $owner->newQuery()->whereKey($owner->getKey())->lockForUpdate()->first() ?? throw new NotFound;
                $previous = $row->getAttribute($column);
                $row->setAttribute($column, $key);
                $this->versioned->save($row);
                $owner->setRawAttributes($row->getAttributes(), true);
                $this->audit->event($action, $subject, (string) $row->getAttribute('ulid'), ['has_image' => $previous !== null], ['has_image' => true]);
                if (is_string($previous)) {
                    $this->transactions->afterCommit(fn () => $this->storage->delete($previous, $sizes));
                }
            });
        } catch (\Throwable $e) {
            $this->storage->delete($key, $sizes);
            throw $e;
        }
    }

    /**
     * @param  'image_key'|'logo_key'  $column
     * @param  list<int>  $sizes
     */
    public function remove(Model $owner, string $column, array $sizes, string $action, string $subject): void
    {
        $this->transactions->run(function () use ($owner, $column, $sizes, $action, $subject): void {
            $row = $owner->newQuery()->whereKey($owner->getKey())->lockForUpdate()->first() ?? throw new NotFound;
            $previous = $row->getAttribute($column);
            if (! is_string($previous)) {
                return;
            }
            $row->setAttribute($column, null);
            $this->versioned->save($row);
            $owner->setRawAttributes($row->getAttributes(), true);
            $this->audit->event($action, $subject, (string) $row->getAttribute('ulid'), ['has_image' => true], ['has_image' => false]);
            $this->transactions->afterCommit(fn () => $this->storage->delete($previous, $sizes));
        });
    }

    public function bytes(?string $key, int $size): ?string
    {
        return $key === null ? null : $this->storage->get($key, $size);
    }
}
