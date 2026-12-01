<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Publishing;

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Application\CatalogAudit;
use Modules\Catalog\Application\Profiles\ProfileBuilder;
use Modules\Catalog\Contracts\Events\CatalogPublished;
use Modules\Catalog\Domain\Problem;
use Modules\Catalog\Domain\PublishValidator;
use Modules\Catalog\Domain\SnapshotHasher;
use Modules\Catalog\Infrastructure\Persistence\DiscountTypeRecord;
use Modules\Catalog\Infrastructure\Persistence\PageItemRecord;
use Modules\Catalog\Infrastructure\Persistence\PageRecord;
use Modules\Catalog\Infrastructure\Persistence\ProductRecord;
use Modules\Catalog\Infrastructure\Persistence\ProfileRecord;
use Modules\Catalog\Infrastructure\Persistence\ProfileVersionRecord;
use Modules\Catalog\Infrastructure\Persistence\Versioned;
use Modules\Shared\Application\EventBus;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\Exceptions\PreconditionFailed;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\UlidGenerator;

/**
 * Validate, publish, version history and restore (spec 08 §2, ADR 029 items 10–12). Versions are immutable and
 * numbered without gaps per profile: publish locks the profile row and checks the draft ETag the caller validated.
 */
final readonly class ProfilePublisher
{
    public function __construct(
        private TransactionManager $transactions,
        private DraftSnapshotBuilder $snapshots,
        private Versioned $versioned,
        private CatalogAudit $audit,
        private ProfileBuilder $profiles,
        private EventBus $events,
        private Clock $clock,
        private UlidGenerator $ulids,
    ) {}

    /** @return list<Problem> */
    public function validate(ProfileRecord $profile): array
    {
        return PublishValidator::validate($this->snapshots->build($profile));
    }

    /** True when the draft differs from the latest published version (or nothing was published yet). */
    public function hasUnpublishedChanges(ProfileRecord $profile): bool
    {
        if ($profile->published_version === null) {
            return true;
        }
        $hash = ProfileVersionRecord::query()->where('profile_id', $profile->id)->where('version', $profile->published_version)->value('snapshot_hash');

        return $hash !== SnapshotHasher::hash($this->snapshots->build($profile));
    }

    public function publish(ProfileRecord $target, int $readVersion, ?string $note, string $actorUlid): ProfileVersionRecord
    {
        return $this->transactions->run(function () use ($target, $readVersion, $note, $actorUlid): ProfileVersionRecord {
            $profile = ProfileRecord::query()->whereKey($target->id)->lockForUpdate()->first() ?? throw new NotFound;
            $this->profiles->assertActive($profile);
            if ($profile->version !== $readVersion) {
                throw new PreconditionFailed;
            }
            $snapshot = $this->snapshots->build($profile);
            $problems = PublishValidator::validate($snapshot);
            if ($problems !== []) {
                throw self::invalid($problems);
            }
            $next = ((int) ProfileVersionRecord::query()->where('profile_id', $profile->id)->max('version')) + 1;
            $hash = SnapshotHasher::hash($snapshot);
            $version = new ProfileVersionRecord;
            $version->profile_id = $profile->id;
            $version->version = $next;
            $version->snapshot = $snapshot;
            $version->snapshot_hash = $hash;
            $version->published_by = $actorUlid;
            $version->published_at = $this->clock->now()->format('Y-m-d H:i:s.u');
            $version->note = $note === null || trim($note) === '' ? null : trim($note);
            $version->save();
            // The draft itself did not change, so its ETag (version) stays.
            ProfileRecord::query()->whereKey($profile->id)->update(['published_version' => $next]);
            $target->published_version = $next;
            $target->syncOriginalAttribute('published_version');

            $this->audit->event('catalog.published', ProfileBuilder::SUBJECT, $profile->ulid, ['published_version' => $profile->published_version],
                ['published_version' => $next, 'snapshot_hash' => $hash], $version->note);
            $event = new CatalogPublished($this->ulids->generate(), $this->clock->now(), $profile->ulid, $next, $hash);
            $this->transactions->afterCommit(fn () => $this->events->publish($event));

            return $version;
        });
    }

    public function version(ProfileRecord $profile, int $number): ProfileVersionRecord
    {
        return ProfileVersionRecord::query()->where('profile_id', $profile->id)->where('version', $number)->first() ?? throw new NotFound;
    }

    /**
     * Replaces the draft with what a version published (ADR 029 item 11): settings, discount types, pages and items.
     * Products keep their current data; history stays as it is.
     */
    public function restore(ProfileRecord $target, int $number, int $readVersion): ProfileRecord
    {
        return $this->transactions->run(function () use ($target, $number, $readVersion): ProfileRecord {
            $profile = ProfileRecord::query()->whereKey($target->id)->lockForUpdate()->first() ?? throw new NotFound;
            $this->profiles->assertActive($profile);
            if ($profile->version !== $readVersion) {
                throw new PreconditionFailed;
            }
            $snapshot = $this->version($profile, $number)->snapshot;
            $before = $this->profiles->snapshot($profile);
            /** @var array<string, mixed> $settings */
            $settings = $snapshot['profile'];
            foreach (['name', 'theme_color', 'tax_mode', 'vat_ppm', 'payment_methods', 'receipt_header', 'receipt_footer', 'attribute_schema'] as $field) {
                $profile->setAttribute($field, $settings[$field]);
            }

            DB::table('cat_profile_discount_types')->where('profile_id', $profile->id)->delete();
            $typeIds = DiscountTypeRecord::query()->whereIn('ulid', array_column((array) $snapshot['discount_types'], 'id') ?: [''])->pluck('id')->all();
            DB::table('cat_profile_discount_types')->insert(array_map(fn ($id) => ['profile_id' => $profile->id, 'discount_type_id' => (int) $id], $typeIds));

            PageRecord::query()->where('profile_id', $profile->id)->delete(); // items cascade
            $productIds = ProductRecord::query()->whereIn('ulid', collect((array) $snapshot['pages'])->pluck('items')->flatten(1)->pluck('product_id')->unique()->all() ?: [''])
                ->pluck('id', 'ulid')->all();
            foreach (array_values((array) $snapshot['pages']) as $sort => $pageSnapshot) {
                $page = new PageRecord;
                $page->ulid = PageRecord::query()->where('ulid', $pageSnapshot['id'])->exists() ? $this->ulids->generate()->value : $pageSnapshot['id'];
                $page->profile_id = $profile->id;
                $page->name = $pageSnapshot['name'];
                $page->icon = $pageSnapshot['icon'];
                $page->sort = $sort;
                $page->layout = $pageSnapshot['layout'];
                $this->versioned->save($page);
                foreach (array_values((array) $pageSnapshot['items']) as $position => $itemSnapshot) {
                    if (! isset($productIds[$itemSnapshot['product_id']])) {
                        continue;
                    }
                    $item = new PageItemRecord;
                    $item->page_id = $page->id;
                    $item->product_id = (int) $productIds[$itemSnapshot['product_id']];
                    $item->position = $position;
                    $item->price_override_centavos = $itemSnapshot['price_override_centavos'];
                    $item->tile_color = $itemSnapshot['tile_color'];
                    $item->setAttribute('attributes', $itemSnapshot['attributes']);
                    $item->save();
                }
            }
            $this->versioned->touch($profile);
            $this->audit->event('profile.restored', ProfileBuilder::SUBJECT, $profile->ulid, $before, $this->profiles->snapshot($profile) + ['restored_from_version' => $number]);

            return $profile;
        });
    }

    /** @param list<Problem> $problems */
    public static function invalid(array $problems): DomainRuleViolation
    {
        $count = count($problems);
        $errors = [];
        foreach ($problems as $problem) {
            $errors[$problem->path][] = $problem->message;
        }

        return new DomainRuleViolation(
            'CATALOG_PUBLISH_INVALID',
            $count === 1 ? 'Fix 1 problem before publishing.' : "Fix {$count} problems before publishing.",
            ['problems' => array_map(fn (Problem $p) => $p->toArray(), $problems), 'errors' => $errors],
        );
    }
}
