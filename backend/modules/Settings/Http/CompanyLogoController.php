<?php

declare(strict_types=1);

namespace Modules\Settings\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Modules\Settings\Application\CompanyLogoStorage;
use Modules\Settings\Application\UploadCompanyLogo;
use Modules\Settings\Contracts\SettingsReader;
use Modules\Shared\Application\Exceptions\NotFound;
use Symfony\Component\HttpFoundation\Response;

/** The company logo: upload (VAL-05) and the public, always-PNG download (ADR 026 item 7). */
final class CompanyLogoController
{
    public function store(UploadLogoRequest $request, UploadCompanyLogo $upload): JsonResponse
    {
        /** @var UploadedFile $file */
        $file = $request->file('logo');
        $bytes = (string) file_get_contents($file->getRealPath() ?: throw new NotFound);

        return SettingsController::groupResponse($upload->handle($bytes));
    }

    public function show(SettingsReader $settings, CompanyLogoStorage $storage): Response
    {
        $key = $settings->get('company', 'logo_key');
        $png = is_string($key) && $key !== '' ? $storage->get($key) : null;
        if ($png === null) {
            throw new NotFound('NOT_FOUND', 'No company logo has been uploaded.');
        }

        return new Response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Length' => (string) strlen($png),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }
}
