<?php

declare(strict_types=1);

namespace Modules\Catalog\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Modules\Catalog\Application\Images\CatalogImages;
use Modules\Catalog\Application\Products\ProductCatalog;
use Modules\Catalog\Application\Products\ProductList;
use Modules\Catalog\Http\Requests\ComponentsRequest;
use Modules\Catalog\Http\Requests\ImageUploadRequest;
use Modules\Catalog\Http\Requests\ModifiersRequest;
use Modules\Catalog\Http\Requests\ProductRequest;
use Modules\Catalog\Infrastructure\Persistence\ProductRecord;
use Modules\Shared\Application\Exceptions\InvalidQueryParameter;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\ListQuery;
use Modules\Shared\Http\Concerns\HandlesETags;

/** The product library (spec 08 §3.3, §5). */
final class ProductsController
{
    use HandlesETags;
    use Responds;

    public function __construct(
        private readonly ProductCatalog $products,
        private readonly CatalogPresenter $presenter,
        private readonly CatalogImages $images,
    ) {}

    public function index(Request $request, ProductList $list): JsonResponse
    {
        /** @var array<array-key, mixed> $query */
        $query = $request->query();
        $page = $list->page(ListQuery::fromArray($query, ProductList::spec()));
        $link = function (int $number) use ($request, $query, $page): string {
            $params = array_merge($query, ['page' => ['number' => $number, 'size' => $page->size]]);

            return '/'.$request->path().'?'.str_replace(['%5B', '%5D'], ['[', ']'], http_build_query($params));
        };
        /** @var list<ProductRecord> $items */
        $items = $page->items;

        return new JsonResponse([
            'data' => array_map(fn (ProductRecord $p) => $this->presenter->product($p), $items),
            'meta' => $page->meta(),
            'links' => [
                'next' => $page->number < $page->totalPages() ? $link($page->number + 1) : null,
                'prev' => $page->number > 1 ? $link(min($page->number - 1, max(1, $page->totalPages()))) : null,
            ],
        ], 200, ['Cache-Control' => 'no-store, private'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function store(ProductRequest $request): JsonResponse
    {
        /** @var array{type: string, sku: string, name: string, base_price_centavos: int} $input */
        $input = $request->validated();
        $product = $this->products->create($input);

        return self::one($this->presenter->productDetail($product), 201, '/api/v1/catalog/products/'.$product->ulid);
    }

    public function show(string $product): JsonResponse
    {
        return self::one($this->presenter->productDetail($this->products->find($product)));
    }

    public function update(ProductRequest $request, string $product): JsonResponse
    {
        $record = $this->products->find($product);
        $this->assertIfMatch($request, $this->etag($record->ulid, $record->version));

        return self::one($this->presenter->productDetail($this->products->update($record, $request->validated())));
    }

    public function destroy(Request $request, string $product): JsonResponse
    {
        $record = $this->products->find($product);
        $this->assertIfMatch($request, $this->etag($record->ulid, $record->version));

        return self::one($this->presenter->productDetail($this->products->archive($record)));
    }

    public function modifiers(ModifiersRequest $request, string $product): JsonResponse
    {
        $record = $this->products->find($product);
        $this->assertIfMatch($request, $this->etag($record->ulid, $record->version));
        /** @var list<array{name: string, min_select: int, max_select: int, options: list<array{name: string, price_delta_centavos: int, active?: bool}>}> $groups */
        $groups = $request->validated('groups');

        return self::one($this->presenter->productDetail($this->products->replaceModifiers($record, $groups)));
    }

    public function components(ComponentsRequest $request, string $product): JsonResponse
    {
        $record = $this->products->find($product);
        $this->assertIfMatch($request, $this->etag($record->ulid, $record->version));
        /** @var list<array{product_id: string, qty: int}> $components */
        $components = $request->validated('components');

        return self::one($this->presenter->productDetail($this->products->replaceComponents($record, $components)));
    }

    public function uploadImage(ImageUploadRequest $request, string $product): JsonResponse
    {
        $record = $this->products->find($product);
        /** @var UploadedFile $file */
        $file = $request->file('image');
        $bytes = (string) file_get_contents($file->getRealPath() ?: throw new NotFound);
        $this->images->replace($record, 'image_key', CatalogImages::PRODUCT_SIZES, $bytes, 'image', 'product.image_updated', ProductCatalog::SUBJECT);

        return self::one($this->presenter->productDetail($this->products->find($product)));
    }

    public function removeImage(string $product): JsonResponse
    {
        $record = $this->products->find($product);
        $this->images->remove($record, 'image_key', CatalogImages::PRODUCT_SIZES, 'product.image_removed', ProductCatalog::SUBJECT);

        return self::one($this->presenter->productDetail($this->products->find($product)));
    }

    public function image(Request $request, string $product): Response
    {
        $size = (int) $request->query('size', '480');
        if (! in_array($size, CatalogImages::PRODUCT_SIZES, true)) {
            throw new InvalidQueryParameter('INVALID_QUERY_PARAMETER', 'size must be 160 or 480.', ['parameter' => 'size']);
        }

        return self::webp($this->images->bytes($this->products->find($product)->image_key, $size));
    }

    public static function webp(?string $bytes): Response
    {
        if ($bytes === null) {
            throw new NotFound('NOT_FOUND', 'There is no image.');
        }

        return new Response($bytes, 200, [
            'Content-Type' => 'image/webp',
            'Content-Length' => (string) strlen($bytes),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }
}
