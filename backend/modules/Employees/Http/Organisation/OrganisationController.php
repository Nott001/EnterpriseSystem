<?php

declare(strict_types=1);

namespace Modules\Employees\Http\Organisation;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Employees\Application\Organisation\OrganisationUnits;
use Modules\Employees\Infrastructure\Persistence\DepartmentRecord;
use Modules\Employees\Infrastructure\Persistence\PositionRecord;
use Modules\Shared\Application\Exceptions\InvalidQueryParameter;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Http\Concerns\HandlesETags;

/**
 * Departments and positions (spec 07 §5). Small reference lists, returned whole (no paging) sorted by code.
 * Each item carries its ETag, built from ulid and updated_at (the tables have no version column).
 */
final class OrganisationController
{
    use HandlesETags;

    public function __construct(private readonly OrganisationUnits $units) {}

    public function departments(Request $request): JsonResponse
    {
        $query = DepartmentRecord::query()->orderBy('code');
        $active = self::activeFilter($request);
        if ($active !== null) {
            $query->where('active', $active);
        }
        $counts = self::employeeCounts('department_id');

        return self::list(array_values(array_map(fn (DepartmentRecord $d) => $this->department($d, $counts), $query->get()->all())));
    }

    public function storeDepartment(DepartmentRequest $request): JsonResponse
    {
        /** @var array{code: string, name: string, active?: bool} $input */
        $input = $request->validated();

        return $this->created($this->department($this->units->createDepartment($input)), '/api/v1/departments/');
    }

    public function updateDepartment(DepartmentRequest $request, string $department): JsonResponse
    {
        $record = DepartmentRecord::query()->where('ulid', $department)->first() ?? throw new NotFound;
        $this->assertIfMatch($request, $this->unitEtag($record->ulid, $record->updated_at));
        /** @var array{name?: string, active?: bool} $input */
        $input = $request->validated();

        return self::one($this->department($this->units->updateDepartment($record, $record->updated_at, $input)));
    }

    public function positions(Request $request): JsonResponse
    {
        $query = PositionRecord::query()->with('department')->orderBy('code');
        $active = self::activeFilter($request);
        if ($active !== null) {
            $query->where('active', $active);
        }
        $department = $request->query('filter')['department'] ?? null;
        if ($department !== null) {
            if (! is_string($department)) {
                throw new InvalidQueryParameter('INVALID_QUERY_PARAMETER', 'filter[department] must be a single value.', ['parameter' => 'filter[department]']);
            }
            $query->where('department_id', DepartmentRecord::query()->where('ulid', $department)->value('id') ?? 0);
        }
        $counts = self::employeeCounts('position_id');

        return self::list(array_values(array_map(fn (PositionRecord $p) => $this->position($p, $counts), $query->get()->all())));
    }

    public function storePosition(PositionRequest $request): JsonResponse
    {
        /** @var array{code: string, title: string, department_id?: string|null, active?: bool} $input */
        $input = $request->validated();

        return $this->created($this->position($this->units->createPosition($input)), '/api/v1/positions/');
    }

    public function updatePosition(PositionRequest $request, string $position): JsonResponse
    {
        $record = PositionRecord::query()->where('ulid', $position)->first() ?? throw new NotFound;
        $this->assertIfMatch($request, $this->unitEtag($record->ulid, $record->updated_at));
        /** @var array{title?: string, department_id?: string|null, active?: bool} $input */
        $input = $request->validated();

        return self::one($this->position($this->units->updatePosition($record, $record->updated_at, $input)));
    }

    private function unitEtag(string $ulid, string $updatedAt): string
    {
        return '"'.substr(hash('sha256', $ulid.':'.$updatedAt), 0, 32).'"';
    }

    /**
     * @param  array<int, int>|null  $counts
     * @return array<string, mixed>
     */
    private function department(DepartmentRecord $d, ?array $counts = null): array
    {
        $counts ??= self::employeeCounts('department_id', $d->id);

        return [
            'id' => $d->ulid,
            'code' => $d->code,
            'name' => $d->name,
            'active' => $d->active,
            'employee_count' => $counts[$d->id] ?? 0,
            'etag' => $this->unitEtag($d->ulid, $d->updated_at),
        ];
    }

    /**
     * @param  array<int, int>|null  $counts
     * @return array<string, mixed>
     */
    private function position(PositionRecord $p, ?array $counts = null): array
    {
        $counts ??= self::employeeCounts('position_id', $p->id);
        $p->loadMissing('department');

        return [
            'id' => $p->ulid,
            'code' => $p->code,
            'title' => $p->title,
            'department' => $p->department === null ? null : ['id' => $p->department->ulid, 'code' => $p->department->code, 'name' => $p->department->name],
            'active' => $p->active,
            'employee_count' => $counts[$p->id] ?? 0,
            'etag' => $this->unitEtag($p->ulid, $p->updated_at),
        ];
    }

    /** @return array<int, int> Active employees per department or position id. */
    private static function employeeCounts(string $column, ?int $only = null): array
    {
        /** @var array<int, int> */
        return DB::table('hr_employees')
            ->where('status', 'active')
            ->when($only !== null, fn ($q) => $q->where($column, $only))
            ->groupBy($column)
            ->pluck(DB::raw('COUNT(*)'), $column)
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    private static function activeFilter(Request $request): ?bool
    {
        $filter = $request->query('filter');
        if (! is_array($filter) || ! array_key_exists('active', $filter)) {
            return null;
        }

        return match ($filter['active']) {
            '1', 'true' => true,
            '0', 'false' => false,
            default => throw new InvalidQueryParameter('INVALID_QUERY_PARAMETER', 'filter[active] must be 1 or 0.', ['parameter' => 'filter[active]']),
        };
    }

    /** @param list<array<string, mixed>> $items */
    private static function list(array $items): JsonResponse
    {
        return new JsonResponse(['data' => $items], 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** @param array<string, mixed> $item */
    private static function one(array $item, int $status = 200): JsonResponse
    {
        return new JsonResponse(['data' => $item, 'meta' => ['etag' => $item['etag']]], $status, ['ETag' => (string) $item['etag']], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** @param array<string, mixed> $item */
    private function created(array $item, string $base): JsonResponse
    {
        $response = self::one($item, 201);
        $response->headers->set('Location', $base.$item['id']);

        return $response;
    }
}
