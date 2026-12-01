<?php

declare(strict_types=1);

namespace Modules\Catalog\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Modules\Catalog\Application\Images\CatalogImages;
use Modules\Catalog\Application\Products\ProductCatalog;
use Modules\Catalog\Application\Profiles\PageEditor;
use Modules\Catalog\Application\Profiles\ProfileBuilder;
use Modules\Catalog\Application\Publishing\ProfilePublisher;
use Modules\Catalog\Domain\Problem;
use Modules\Catalog\Http\Requests\AttributesRequest;
use Modules\Catalog\Http\Requests\ImageUploadRequest;
use Modules\Catalog\Http\Requests\PageItemsRequest;
use Modules\Catalog\Http\Requests\PageOrderRequest;
use Modules\Catalog\Http\Requests\PageRequest;
use Modules\Catalog\Http\Requests\ProfileRequest;
use Modules\Catalog\Http\Requests\PublishRequest;
use Modules\Catalog\Infrastructure\Persistence\PageRecord;
use Modules\Catalog\Infrastructure\Persistence\ProfileRecord;
use Modules\Catalog\Infrastructure\Persistence\ProfileVersionRecord;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Shared\Application\Exceptions\InvalidQueryParameter;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\Exceptions\Unauthenticated;
use Modules\Shared\Http\Concerns\HandlesETags;

/** POS profiles, their subpages and placements, and publishing (spec 08 §3.1–3.2, §5). */
final class ProfilesController
{
    use HandlesETags;
    use Responds;

    public function __construct(
        private readonly ProfileBuilder $profiles,
        private readonly PageEditor $pages,
        private readonly ProfilePublisher $publisher,
        private readonly CatalogPresenter $presenter,
        private readonly CatalogImages $images,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $status = $request->query('filter')['status'] ?? null;
        if ($status !== null && ! in_array($status, ['active', 'archived'], true)) {
            throw new InvalidQueryParameter('INVALID_QUERY_PARAMETER', 'filter[status] must be active or archived.', ['parameter' => 'filter[status]']);
        }
        $query = ProfileRecord::query()->orderBy('name');
        if (is_string($status)) {
            $query->where('status', $status);
        }

        return self::many($query->get()->map(fn (ProfileRecord $p) => $this->presenter->profileSummary($p))->values()->all());
    }

    public function store(ProfileRequest $request): JsonResponse
    {
        $profile = $this->profiles->create($request->validated());

        return self::one($this->presenter->profileDetail($profile), 201, '/api/v1/catalog/profiles/'.$profile->ulid);
    }

    public function show(string $profile): JsonResponse
    {
        return self::one($this->presenter->profileDetail($this->profiles->find($profile)));
    }

    public function update(ProfileRequest $request, string $profile): JsonResponse
    {
        $record = $this->locked($request, $profile);

        return self::one($this->presenter->profileDetail($this->profiles->update($record, $request->validated())));
    }

    public function duplicate(string $profile): JsonResponse
    {
        $copy = $this->profiles->duplicate($this->profiles->find($profile));

        return self::one($this->presenter->profileDetail($copy), 201, '/api/v1/catalog/profiles/'.$copy->ulid);
    }

    public function archive(string $profile): JsonResponse
    {
        return self::one($this->presenter->profileDetail($this->profiles->archive($this->profiles->find($profile))));
    }

    public function unarchive(string $profile): JsonResponse
    {
        return self::one($this->presenter->profileDetail($this->profiles->unarchive($this->profiles->find($profile))));
    }

    public function uploadLogo(ImageUploadRequest $request, string $profile): JsonResponse
    {
        $record = $this->profiles->find($profile);
        $this->profiles->assertActive($record);
        /** @var UploadedFile $file */
        $file = $request->file('image');
        $bytes = (string) file_get_contents($file->getRealPath() ?: throw new NotFound);
        $this->images->replace($record, 'logo_key', CatalogImages::LOGO_SIZES, $bytes, 'image', 'profile.logo_updated', ProfileBuilder::SUBJECT);

        return self::one($this->presenter->profileDetail($this->profiles->find($profile)));
    }

    public function removeLogo(string $profile): JsonResponse
    {
        $record = $this->profiles->find($profile);
        $this->profiles->assertActive($record);
        $this->images->remove($record, 'logo_key', CatalogImages::LOGO_SIZES, 'profile.logo_removed', ProfileBuilder::SUBJECT);

        return self::one($this->presenter->profileDetail($this->profiles->find($profile)));
    }

    public function logo(string $profile): Response
    {
        return ProductsController::webp($this->images->bytes($this->profiles->find($profile)->logo_key, 480));
    }

    public function pages(string $profile): JsonResponse
    {
        $record = $this->profiles->find($profile);

        return self::many(PageRecord::query()->where('profile_id', $record->id)->orderBy('sort')->get()
            ->map(fn (PageRecord $p) => $this->presenter->page($p))->values()->all(), ['profile_etag' => $this->etag($record->ulid, $record->version)]);
    }

    public function storePage(PageRequest $request, string $profile): JsonResponse
    {
        /** @var array{name: string, icon?: string|null, layout?: array<string, mixed>} $input */
        $input = $request->validated();
        $page = $this->pages->create($this->profiles->find($profile), $input);

        return $this->pageResponse($page, 201);
    }

    public function updatePage(PageRequest $request, string $page): JsonResponse
    {
        $record = $this->page($request, $page);
        /** @var array{name?: string, icon?: string|null, layout?: array<string, mixed>} $input */
        $input = $request->validated();

        return $this->pageResponse($this->pages->update($record, $input));
    }

    public function destroyPage(Request $request, string $page): JsonResponse
    {
        $profile = $this->pages->delete($this->page($request, $page));

        return self::one($this->presenter->profileDetail($this->profiles->find($profile->ulid)));
    }

    public function orderPages(PageOrderRequest $request, string $profile): JsonResponse
    {
        /** @var list<string> $ids */
        $ids = $request->validated('page_ids');
        $this->pages->reorder($this->profiles->find($profile), $ids);

        return self::one($this->presenter->profileDetail($this->profiles->find($profile)));
    }

    public function replaceItems(PageItemsRequest $request, string $page): JsonResponse
    {
        $record = $this->page($request, $page);
        /** @var list<array{product_id: string, price_override_centavos?: int|null, tile_color?: string|null, attributes?: array<string, mixed>|null}> $items */
        $items = $request->validated('items');

        return $this->pageResponse($this->pages->replaceItems($record, $items));
    }

    public function productAttributes(AttributesRequest $request, ProductCatalog $products, string $profile, string $product): JsonResponse
    {
        /** @var array<string, mixed> $attributes */
        $attributes = $request->validated('attributes');
        $this->pages->setProductAttributes($this->profiles->find($profile), $products->find($product), $attributes);

        return self::one($this->presenter->productDetail($products->find($product)));
    }

    public function validateDraft(string $profile): JsonResponse
    {
        $problems = $this->publisher->validate($this->profiles->find($profile));

        return new JsonResponse(['data' => ['valid' => $problems === [], 'problems' => array_map(fn (Problem $p) => $p->toArray(), $problems)]], 200,
            ['Cache-Control' => 'no-store, private'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function publish(PublishRequest $request, CurrentUser $current, string $profile): JsonResponse
    {
        $record = $this->locked($request, $profile);
        $actor = $current->identity() ?? throw new Unauthenticated;
        $note = $request->validated('note');
        $version = $this->publisher->publish($record, $record->version, is_string($note) ? $note : null, $actor->ulid);

        return self::one($this->presenter->version($version, false) + ['profile' => $this->presenter->profileSummary($this->profiles->find($profile))], 201,
            '/api/v1/catalog/profiles/'.$profile.'/versions/'.$version->version);
    }

    public function versions(string $profile): JsonResponse
    {
        $record = $this->profiles->find($profile);

        return self::many(ProfileVersionRecord::query()->where('profile_id', $record->id)->orderByDesc('version')
            ->get(['id', 'profile_id', 'version', 'snapshot_hash', 'published_by', 'published_at', 'note'])
            ->map(fn (ProfileVersionRecord $v) => $this->presenter->version($v, false))->values()->all());
    }

    public function version(string $profile, int $version): JsonResponse
    {
        return self::one($this->presenter->version($this->publisher->version($this->profiles->find($profile), $version), true));
    }

    public function restore(Request $request, string $profile, int $version): JsonResponse
    {
        $record = $this->locked($request, $profile);
        $this->publisher->restore($record, $version, $record->version);

        return self::one($this->presenter->profileDetail($this->profiles->find($profile)));
    }

    private function locked(Request $request, string $profile): ProfileRecord
    {
        $record = $this->profiles->find($profile);
        $this->assertIfMatch($request, $this->etag($record->ulid, $record->version));

        return $record;
    }

    private function page(Request $request, string $page): PageRecord
    {
        $record = PageRecord::query()->where('ulid', $page)->first() ?? throw new NotFound;
        $this->assertIfMatch($request, $this->etag($record->ulid, $record->version));

        return $record;
    }

    private function pageResponse(PageRecord $page, int $status = 200): JsonResponse
    {
        $profile = ProfileRecord::query()->whereKey($page->profile_id)->firstOrFail();
        $response = self::one($this->presenter->page($page), $status);
        $data = $response->getData(true);
        $data['meta']['profile_etag'] = $this->etag($profile->ulid, $profile->version);
        $response->setData($data);

        return $response;
    }
}
