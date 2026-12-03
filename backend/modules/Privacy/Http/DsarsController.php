<?php

declare(strict_types=1);

namespace Modules\Privacy\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Privacy\Application\Dsars\AnonymizeSubject;
use Modules\Privacy\Application\Dsars\CloseDsar;
use Modules\Privacy\Application\Dsars\CreateDsar;
use Modules\Privacy\Application\Dsars\DsarAttachments;
use Modules\Privacy\Application\Dsars\DsarPresenter;
use Modules\Privacy\Application\Dsars\ExportDsar;
use Modules\Privacy\Application\Dsars\UpdateDsar;
use Modules\Privacy\Infrastructure\Dsars\DsarStore;
use Modules\Shared\Application\Exceptions\Unauthenticated;
use Modules\Shared\Application\ListQuery;
use Modules\Shared\Application\ListQuerySpec;
use Modules\Shared\Http\Concerns\HandlesETags;

/** The DSAR register (spec 12 §2.1 and §4, ADR 037 items 5–12). */
final class DsarsController
{
    use HandlesETags;

    private const JSON = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    public function __construct(
        private readonly CurrentUser $current,
        private readonly DsarStore $store,
        private readonly DsarPresenter $presenter,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var array<array-key, mixed> $query */
        $query = $request->query();
        $page = $this->store->page(ListQuery::fromArray($query, new ListQuerySpec(['due_at', 'received_at', 'status'], ['status', 'type'], 'due_at')));

        return new JsonResponse([
            'data' => array_map($this->presenter->item(...), $page->items),
            'meta' => $page->meta(),
        ], 200, ['Cache-Control' => 'no-store, private'], self::JSON);
    }

    public function store(CreateDsarRequest $request, CreateDsar $create): JsonResponse
    {
        $ulid = $create->handle(
            (string) $request->validated('type'),
            (string) $request->validated('requester_name'),
            (string) $request->validated('requester_contact'),
            self::nullable($request->validated('subject_employee_id')),
            self::nullable($request->validated('subject_user_id')),
            $this->actor(),
        );

        return $this->detail($ulid, 201)->header('Location', '/api/v1/privacy/dsars/'.$ulid);
    }

    public function show(string $dsar): JsonResponse
    {
        return $this->detail($dsar);
    }

    public function update(UpdateDsarRequest $request, UpdateDsar $update, string $dsar): JsonResponse
    {
        /** @var array{status?: string, legal_basis_note?: string, outcome?: string, due_at?: string, reason?: string} $input */
        $input = $request->validated();
        $update->handle($dsar, $input, $this->actor(), fn (\stdClass $row) => $this->assertIfMatch($request, $this->etag((string) $row->ulid, (int) $row->version)));

        return $this->detail($dsar);
    }

    public function verify(UpdateDsar $update, string $dsar): JsonResponse
    {
        $update->handle($dsar, ['status' => 'verified'], $this->actor());

        return $this->detail($dsar);
    }

    public function export(ExportDsar $export, string $dsar): JsonResponse
    {
        // The passphrase is in this response only (ADR 037 item 8).
        return new JsonResponse(['data' => $export->handle($dsar, $this->actor())], 201, ['Cache-Control' => 'no-store, private'], self::JSON);
    }

    public function anonymize(AnonymizeSubject $anonymize, string $dsar): JsonResponse
    {
        $anonymize->handle($dsar, $this->actor());

        return $this->detail($dsar);
    }

    public function close(CloseDsar $close, string $dsar): JsonResponse
    {
        $close->handle($dsar, $this->actor());

        return $this->detail($dsar);
    }

    public function attach(UploadDsarAttachmentRequest $request, DsarAttachments $attachments, string $dsar): JsonResponse
    {
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $added = $attachments->add($dsar, (string) file_get_contents((string) $file->getRealPath()), $this->actor());

        return new JsonResponse(['data' => $added], 201, ['Cache-Control' => 'no-store, private'], self::JSON);
    }

    public function attachment(DsarAttachments $attachments, string $dsar, string $attachment): Response
    {
        $file = $attachments->download($dsar, $attachment, $this->actor());
        $extension = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$file['media_type']] ?? 'bin';

        return new Response($file['bytes'], 200, [
            'Content-Type' => $file['media_type'],
            'Content-Length' => (string) strlen($file['bytes']),
            'Content-Disposition' => sprintf('attachment; filename="dsar-%s-%s.%s"', $dsar, $attachment, $extension),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function detail(string $ulid, int $status = 200): JsonResponse
    {
        $row = $this->store->find($ulid);
        $etag = $this->etag((string) $row->ulid, (int) $row->version);

        return new JsonResponse(
            ['data' => $this->presenter->detail($row), 'meta' => ['etag' => $etag]],
            $status,
            ['ETag' => $etag, 'Cache-Control' => 'no-store, private'],
            self::JSON,
        );
    }

    private function actor(): string
    {
        return ($this->current->identity() ?? throw new Unauthenticated)->ulid;
    }

    private static function nullable(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
