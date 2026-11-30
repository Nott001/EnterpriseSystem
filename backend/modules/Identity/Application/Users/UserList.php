<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Users;

use Illuminate\Database\Eloquent\Builder;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Shared\Application\Exceptions\InvalidQueryParameter;
use Modules\Shared\Application\ListQuery;
use Modules\Shared\Application\ListQuerySpec;
use Modules\Shared\Application\Paginator;

/** GET /users: filter by status and role, search username and display name (02 §2). */
final class UserList
{
    public static function spec(): ListQuerySpec
    {
        return new ListQuerySpec(['username', 'display_name', 'last_login_at', 'created_at'], ['status', 'role'], 'username');
    }

    public function page(ListQuery $query): Paginator
    {
        $builder = UserRecord::query();

        if (isset($query->filters['status'])) {
            $status = $query->filters['status'];
            if (! in_array($status, [UserRecord::STATUS_ACTIVE, UserRecord::STATUS_DISABLED], true)) {
                throw new InvalidQueryParameter('INVALID_QUERY_PARAMETER', 'filter[status] must be active or disabled.', ['parameter' => 'filter[status]']);
            }
            $builder->where('status', $status);
        }
        if (isset($query->filters['role'])) {
            $role = $query->filters['role'];
            $builder->whereExists(fn ($q) => $q->selectRaw('1')->from('iam_user_roles as ur')
                ->join('iam_roles as r', 'r.id', '=', 'ur.role_id')
                ->whereColumn('ur.user_id', 'iam_users.id')
                ->where('r.code', $role));
        }
        if ($query->q !== null) {
            $like = '%'.addcslashes(mb_strtolower($query->q, 'UTF-8'), '\\%_').'%';
            $builder->where(fn (Builder $q) => $q->where('username', 'like', $like)->orWhereRaw('LOWER(display_name) LIKE ?', [$like]));
        }

        $total = (clone $builder)->count();
        foreach ($query->sort as ['field' => $field, 'dir' => $dir]) {
            $builder->orderBy($field, $dir);
        }
        $builder->orderBy('id');

        $items = $builder->forPage($query->pageNumber, $query->pageSize)->get()->all();

        return new Paginator(array_values($items), $query->pageNumber, $query->pageSize, $total);
    }
}
