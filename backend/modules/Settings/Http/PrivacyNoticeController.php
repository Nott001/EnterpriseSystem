<?php

declare(strict_types=1);

namespace Modules\Settings\Http;

use Illuminate\Http\JsonResponse;
use Modules\Settings\Application\MarkdownRenderer;
use Modules\Settings\Application\PublishPrivacyNotice;
use Modules\Settings\Contracts\PrivacyNotice;
use Modules\Settings\Contracts\PrivacyNotices;
use Modules\Shared\Application\Exceptions\NotFound;

/** The privacy notice (DATA-02): the current version is public; publishing a new one needs settings.manage. */
final readonly class PrivacyNoticeController
{
    public function __construct(private MarkdownRenderer $markdown) {}

    public function show(PrivacyNotices $notices): JsonResponse
    {
        $notice = $notices->current()
            ?? throw new NotFound('PRIVACY_NOTICE_NOT_PUBLISHED', 'No privacy notice has been published yet.');

        return $this->respond($notice, 200);
    }

    public function store(PublishNoticeRequest $request, PublishPrivacyNotice $publish): JsonResponse
    {
        $response = $this->respond($publish->handle((string) $request->string('body_md')), 201);
        $response->headers->set('Location', '/api/v1/privacy/notice');

        return $response;
    }

    private function respond(PrivacyNotice $notice, int $status): JsonResponse
    {
        return new JsonResponse(['data' => [
            'version' => $notice->version,
            'published_at' => $notice->publishedAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            'body_md' => $notice->bodyMd,
            'body_html' => $this->markdown->toHtml($notice->bodyMd),
        ]], $status, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
