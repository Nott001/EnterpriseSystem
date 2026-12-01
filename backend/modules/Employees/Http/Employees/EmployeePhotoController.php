<?php

declare(strict_types=1);

namespace Modules\Employees\Http\Employees;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Modules\Employees\Application\Photos\EmployeePhotos;
use Modules\Employees\Infrastructure\Persistence\EmployeeRecord;
use Modules\Employees\Infrastructure\Persistence\EmployeeRepository;
use Modules\Shared\Application\Exceptions\InvalidQueryParameter;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Http\Concerns\HandlesETags;

/** POST, GET and DELETE /employees/{employee}/photo (spec 07 §5, ADR 028 item 9). */
final class EmployeePhotoController
{
    use HandlesETags;

    public function __construct(
        private readonly EmployeeRepository $employees,
        private readonly EmployeePhotos $photos,
        private readonly EmployeePresenter $presenter,
    ) {}

    public function store(UploadPhotoRequest $request, string $employee): JsonResponse
    {
        $record = $this->find($employee);
        /** @var UploadedFile $file */
        $file = $request->file('photo');
        $bytes = (string) file_get_contents($file->getRealPath() ?: throw new NotFound);
        $this->photos->upload($record, $bytes, $request->input('consent') === '1');

        return $this->employeeResponse($this->find($employee));
    }

    public function destroy(string $employee): JsonResponse
    {
        $this->photos->remove($this->find($employee));

        return $this->employeeResponse($this->find($employee));
    }

    public function show(Request $request, string $employee): Response
    {
        $size = $request->query('size', 'full');
        if (! in_array($size, ['full', 'thumb'], true)) {
            throw new InvalidQueryParameter('INVALID_QUERY_PARAMETER', 'size must be thumb or full.', ['parameter' => 'size']);
        }
        $jpeg = $this->photos->bytes($this->find($employee), $size === 'thumb');
        if ($jpeg === null) {
            throw new NotFound('NOT_FOUND', 'This employee has no photo.');
        }

        return new Response($jpeg, 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Length' => (string) strlen($jpeg),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    private function find(string $ulid): EmployeeRecord
    {
        return $this->employees->findByUlid($ulid) ?? throw new NotFound;
    }

    private function employeeResponse(EmployeeRecord $employee): JsonResponse
    {
        $etag = $this->etag($employee->ulid, $employee->version);

        return new JsonResponse(
            ['data' => $this->presenter->detail($employee), 'meta' => ['etag' => $etag]],
            200,
            ['ETag' => $etag, 'Cache-Control' => 'no-store, private'],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }
}
