<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Profiles;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Catalog\Application\CatalogAudit;
use Modules\Catalog\Application\CatalogErrors;
use Modules\Catalog\Domain\AttributeSchema;
use Modules\Catalog\Domain\ThemeContrast;
use Modules\Catalog\Infrastructure\Persistence\DiscountTypeRecord;
use Modules\Catalog\Infrastructure\Persistence\PageItemRecord;
use Modules\Catalog\Infrastructure\Persistence\PageRecord;
use Modules\Catalog\Infrastructure\Persistence\ProfileRecord;
use Modules\Catalog\Infrastructure\Persistence\Versioned;
use Modules\Shared\Application\Exceptions\Conflict;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\UlidGenerator;

/**
 * POS profile settings (spec 08 §2–3): every edit changes the draft and bumps the profile's version (its ETag).
 * Archive, unarchive and duplicate (ADR 029 item 14). Publishing lives in ProfilePublisher.
 */
final readonly class ProfileBuilder
{
    public const SUBJECT = 'profile';

    public const DEFAULT_THEME = '#2261FA';

    public const PAYMENT_METHODS = ['CASH', 'CARD_EXTERNAL', 'EWALLET_EXTERNAL'];

    public function __construct(
        private TransactionManager $transactions,
        private Versioned $versioned,
        private CatalogAudit $audit,
        private UlidGenerator $ulids,
    ) {}

    /** @param array<string, mixed> $input Validated POST fields. */
    public function create(array $input): ProfileRecord
    {
        return $this->transactions->run(function () use ($input): ProfileRecord {
            $profile = new ProfileRecord;
            $profile->ulid = $this->ulids->generate()->value;
            $profile->name = trim((string) $input['name']);
            $profile->slug = is_string($input['slug'] ?? null) ? $input['slug'] : $this->freeSlug(Str::slug($profile->name) ?: 'profile');
            $profile->theme_color = self::DEFAULT_THEME;
            $profile->tax_mode = 'none';
            $profile->vat_ppm = 120000;
            $profile->payment_methods = ['CASH'];
            $profile->attribute_schema = [];
            $profile->status = 'active';
            $discountIds = $this->apply($profile, $input);
            $this->insertUnique($profile);
            $this->syncDiscountTypes($profile, $discountIds ?? []);
            $this->audit->created('profile.created', self::SUBJECT, $profile->ulid, $this->snapshot($profile));

            return $profile;
        });
    }

    /** @param array<string, mixed> $input Validated PATCH fields. */
    public function update(ProfileRecord $profile, array $input): ProfileRecord
    {
        return $this->transactions->run(function () use ($profile, $input): ProfileRecord {
            $this->assertActive($profile);
            $before = $this->snapshot($profile);
            $oldKeys = array_column($profile->attribute_schema, 'key');
            $discountIds = $this->apply($profile, $input);
            try {
                $this->versioned->save($profile);
            } catch (UniqueConstraintViolationException) {
                throw CatalogErrors::taken('slug', 'Another profile already uses this slug.');
            }
            if ($discountIds !== null) {
                $this->syncDiscountTypes($profile, $discountIds);
                $this->versioned->touch($profile);
            }
            $removed = array_diff($oldKeys, array_column($profile->attribute_schema, 'key'));
            if ($removed !== []) {
                $this->dropAttributeValues($profile, array_values($removed));
            }
            $this->audit->changed('profile.updated', self::SUBJECT, $profile->ulid, $before, $this->snapshot($profile));

            return $profile;
        });
    }

    public function archive(ProfileRecord $profile): ProfileRecord
    {
        return $this->transactions->run(function () use ($profile): ProfileRecord {
            if ($profile->status === 'archived') {
                return $profile;
            }
            if (DB::table('cat_terminal_profiles')->where('profile_id', $profile->id)->exists()) {
                throw CatalogErrors::profileInUse();
            }
            $profile->status = 'archived';
            $this->versioned->save($profile);
            $this->audit->event('profile.archived', self::SUBJECT, $profile->ulid, ['status' => 'active'], ['status' => 'archived']);

            return $profile;
        });
    }

    public function unarchive(ProfileRecord $profile): ProfileRecord
    {
        return $this->transactions->run(function () use ($profile): ProfileRecord {
            if ($profile->status === 'active') {
                return $profile;
            }
            $profile->status = 'active';
            $this->versioned->save($profile);
            $this->audit->event('profile.unarchived', self::SUBJECT, $profile->ulid, ['status' => 'archived'], ['status' => 'active']);

            return $profile;
        });
    }

    /**
     * Deep copy of the draft: settings, discount types, pages and items. The copy is unpublished, has no terminals
     * and no logo (an object is never shared between two profiles, so deleting one can't break the other).
     */
    public function duplicate(ProfileRecord $source): ProfileRecord
    {
        return $this->transactions->run(function () use ($source): ProfileRecord {
            $copy = new ProfileRecord;
            $copy->ulid = $this->ulids->generate()->value;
            $copy->name = Str::limit($source->name, 93, '').' (copy)';
            $copy->slug = $this->freeSlug(Str::limit($source->slug, 58, '').'-copy');
            foreach (['theme_color', 'tax_mode', 'vat_ppm', 'payment_methods', 'receipt_header', 'receipt_footer', 'attribute_schema'] as $field) {
                $copy->setAttribute($field, $source->getAttribute($field));
            }
            $copy->status = 'active';
            $this->insertUnique($copy);
            $this->syncDiscountTypes($copy, array_values(DB::table('cat_profile_discount_types')->where('profile_id', $source->id)->pluck('discount_type_id')->map(fn ($v) => (int) $v)->all()));
            foreach (PageRecord::query()->where('profile_id', $source->id)->orderBy('sort')->get() as $page) {
                $newPage = new PageRecord;
                $newPage->ulid = $this->ulids->generate()->value;
                $newPage->profile_id = $copy->id;
                $newPage->name = $page->name;
                $newPage->icon = $page->icon;
                $newPage->sort = $page->sort;
                $newPage->layout = $page->layout;
                $this->versioned->save($newPage);
                $items = PageItemRecord::query()->where('page_id', $page->id)->orderBy('position')->get();
                foreach ($items as $item) {
                    $newItem = $item->replicate();
                    $newItem->page_id = $newPage->id;
                    $newItem->save();
                }
            }
            $this->audit->event('profile.duplicated', self::SUBJECT, $copy->ulid, [], ['source_profile_id' => $source->ulid, 'name' => $copy->name]);

            return $copy;
        });
    }

    public function find(string $ulid): ProfileRecord
    {
        return ProfileRecord::query()->where('ulid', $ulid)->first() ?? throw new NotFound;
    }

    public function assertActive(ProfileRecord $profile): void
    {
        if ($profile->status !== 'active') {
            throw new Conflict('CATALOG_PROFILE_ARCHIVED', 'This profile is archived. Unarchive it to edit it.');
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<int>|null Discount type ids when the input names them.
     */
    private function apply(ProfileRecord $profile, array $input): ?array
    {
        $errors = [];
        foreach (['name', 'slug', 'tax_mode', 'vat_ppm'] as $field) {
            if (array_key_exists($field, $input)) {
                $profile->setAttribute($field, is_string($input[$field]) ? trim($input[$field]) : $input[$field]);
            }
        }
        foreach (['receipt_header', 'receipt_footer'] as $field) {
            if (array_key_exists($field, $input)) {
                $value = is_string($input[$field]) ? trim($input[$field]) : null;
                $profile->setAttribute($field, $value === '' ? null : $value);
            }
        }
        if (array_key_exists('theme_color', $input)) {
            $colour = strtoupper((string) $input['theme_color']);
            if (! ThemeContrast::passes($colour)) {
                throw CatalogErrors::contrast('theme_color');
            }
            $profile->theme_color = $colour;
        }
        if (array_key_exists('payment_methods', $input)) {
            /** @var list<string> $methods */
            $methods = $input['payment_methods'];
            if (! in_array('CASH', $methods, true)) {
                $errors['payment_methods'] = ['Cash is always accepted.'];
            }
            $profile->payment_methods = array_values(array_filter(self::PAYMENT_METHODS, fn ($m) => in_array($m, $methods, true)));
        }
        if (array_key_exists('attribute_schema', $input)) {
            [$schema, $problems] = AttributeSchema::parse((array) $input['attribute_schema']);
            foreach ($problems as $problem) {
                $errors[$problem->path][] = $problem->message;
            }
            if ($schema !== null) {
                $profile->attribute_schema = $schema->toArray();
            }
        }
        $discountIds = null;
        if (array_key_exists('discount_type_ids', $input)) {
            /** @var list<string> $ulids */
            $ulids = array_values(array_unique((array) $input['discount_type_ids']));
            $types = DiscountTypeRecord::query()->whereIn('ulid', $ulids === [] ? [''] : $ulids)->get();
            if ($types->count() !== count($ulids)) {
                $errors['discount_type_ids'] = ['Choose existing discount types.'];
            }
            $discountIds = array_values($types->pluck('id')->map(fn ($v) => (int) $v)->all());
            $statutory = $types->first(fn (DiscountTypeRecord $t) => $t->kind === 'statutory_senior_pwd');
            if ($statutory !== null && $profile->tax_mode !== 'vat_inclusive') {
                throw CatalogErrors::field('discount_type_ids', "{$statutory->code} needs the VAT-inclusive tax mode.", 'CATALOG_DISCOUNT_INCOMPATIBLE_TAX_MODE');
            }
        } elseif (array_key_exists('tax_mode', $input) && $profile->tax_mode !== 'vat_inclusive' && $profile->exists
            && DB::table('cat_profile_discount_types as l')->join('cat_discount_types as d', 'd.id', '=', 'l.discount_type_id')
                ->where('l.profile_id', $profile->id)->where('d.kind', 'statutory_senior_pwd')->exists()) {
            throw CatalogErrors::field('tax_mode', 'Remove the statutory senior/PWD discount before leaving VAT-inclusive pricing.', 'CATALOG_DISCOUNT_INCOMPATIBLE_TAX_MODE');
        }
        if ($errors !== []) {
            throw CatalogErrors::fields($errors);
        }

        return $discountIds;
    }

    /** @param list<int> $ids */
    private function syncDiscountTypes(ProfileRecord $profile, array $ids): void
    {
        DB::table('cat_profile_discount_types')->where('profile_id', $profile->id)->delete();
        DB::table('cat_profile_discount_types')->insert(array_map(fn (int $id) => ['profile_id' => $profile->id, 'discount_type_id' => $id], $ids));
    }

    /**
     * Removing a custom field removes its values from every placement in the profile.
     *
     * @param  list<string>  $keys
     */
    private function dropAttributeValues(ProfileRecord $profile, array $keys): void
    {
        $items = PageItemRecord::query()->whereIn('page_id', PageRecord::query()->where('profile_id', $profile->id)->select('id'))
            ->whereNotNull('attributes')->get();
        foreach ($items as $item) {
            $values = array_diff_key((array) $item->getAttribute('attributes'), array_flip($keys));
            $item->setAttribute('attributes', $values === [] ? null : $values);
            $item->save();
        }
    }

    private function insertUnique(ProfileRecord $profile): void
    {
        try {
            $this->versioned->save($profile);
        } catch (UniqueConstraintViolationException) {
            throw CatalogErrors::taken('slug', 'Another profile already uses this slug.');
        }
    }

    private function freeSlug(string $base): string
    {
        $base = substr(trim($base, '-'), 0, 60) ?: 'profile';
        $slug = $base;
        for ($n = 2; ProfileRecord::query()->where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    /** @return array<string, mixed> */
    public function snapshot(ProfileRecord $profile): array
    {
        return [
            'name' => $profile->name, 'slug' => $profile->slug, 'theme_color' => $profile->theme_color, 'tax_mode' => $profile->tax_mode,
            'vat_ppm' => (int) $profile->vat_ppm, 'payment_methods' => $profile->payment_methods, 'receipt_header' => $profile->receipt_header,
            'receipt_footer' => $profile->receipt_footer, 'attribute_schema' => $profile->attribute_schema,
            'discount_types' => DB::table('cat_profile_discount_types as l')->join('cat_discount_types as d', 'd.id', '=', 'l.discount_type_id')
                ->where('l.profile_id', $profile->id)->orderBy('d.code')->pluck('d.code')->all(),
        ];
    }
}
