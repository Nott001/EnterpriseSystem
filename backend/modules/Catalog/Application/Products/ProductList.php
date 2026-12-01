<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Products;

use Illuminate\Database\Eloquent\Builder;
use Modules\Catalog\Infrastructure\Persistence\ProductRecord;
use Modules\Shared\Application\Exceptions\InvalidQueryParameter;
use Modules\Shared\Application\ListQuery;
use Modules\Shared\Application\ListQuerySpec;
use Modules\Shared\Application\Paginator;

/**
 * GET /catalog/products: `q` matches the start of the name or SKU (01b: prefix LIKE, no FULLTEXT); filters
 * `active` (1/0), `type` (item/bundle) and `profile` (a profile ULID: products placed on its pages).
 */
final class ProductList
{
    public static function spec(): ListQuerySpec
    {
        return new ListQuerySpec(['name', 'sku', 'base_price_centavos', 'updated_at'], ['active', 'type', 'profile'], 'name');
    }

    public function page(ListQuery $query): Paginator
    {
        $builder = ProductRecord::query();
        if ($query->q !== null) {
            $prefix = addcslashes($query->q, '\\%_').'%';
            $builder->where(fn (Builder $w) => $w->where('name', 'like', $prefix)->orWhere('sku', 'like', $prefix));
        }
        $f = $query->filters;
        if (isset($f['active'])) {
            $builder->where('active', match ($f['active']) {
                '1', 'true' => true,
                '0', 'false' => false,
                default => throw self::invalid('filter[active]', 'filter[active] must be 1 or 0.'),
            });
        }
        if (isset($f['type'])) {
            if (! in_array($f['type'], ['item', 'bundle'], true)) {
                throw self::invalid('filter[type]', 'filter[type] must be item or bundle.');
            }
            $builder->where('type', $f['type']);
        }
        if (isset($f['profile'])) {
            $builder->whereIn('id', fn ($q) => $q->select('i.product_id')->from('cat_page_items as i')
                ->join('cat_pages as pg', 'pg.id', '=', 'i.page_id')
                ->join('cat_profiles as pr', 'pr.id', '=', 'pg.profile_id')
                ->where('pr.ulid', $f['profile']));
        }

        $total = (clone $builder)->count();
        foreach ($query->sort as ['field' => $field, 'dir' => $dir]) {
            $builder->orderBy($field, $dir);
        }
        $builder->orderBy('id');

        return new Paginator(array_values($builder->forPage($query->pageNumber, $query->pageSize)->get()->all()), $query->pageNumber, $query->pageSize, $total);
    }

    private static function invalid(string $parameter, string $message): InvalidQueryParameter
    {
        return new InvalidQueryParameter('INVALID_QUERY_PARAMETER', $message, ['parameter' => $parameter]);
    }
}
