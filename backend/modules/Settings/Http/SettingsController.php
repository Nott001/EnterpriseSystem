<?php

declare(strict_types=1);

namespace Modules\Settings\Http;

use Illuminate\Http\JsonResponse;
use Modules\Settings\Application\CoreSettings;
use Modules\Settings\Application\ReadSettingsGroup;
use Modules\Settings\Application\SettingsGroups;
use Modules\Settings\Application\SettingsGroupView;
use Modules\Settings\Application\UpdateSettingsGroup;
use Modules\Settings\Contracts\SettingDefinition;
use Modules\Settings\Contracts\SettingsSchema;
use Modules\Shared\Application\Exceptions\PreconditionRequired;

/** Schema-driven settings (spec 06 §2): the schema, a group with its ETag, and a partial save. */
final class SettingsController
{
    public function schema(SettingsSchema $schema): JsonResponse
    {
        $groups = [];
        foreach (CoreSettings::GROUPS as $group) {
            $groups[] = [
                'group' => $group,
                'keys' => array_map(self::describe(...), $schema->group($group)),
            ];
        }

        return new JsonResponse(['data' => ['groups' => $groups]], 200, [], JSON_UNESCAPED_SLASHES);
    }

    public function show(string $group, ReadSettingsGroup $read): JsonResponse
    {
        return self::groupResponse($read->handle($group));
    }

    public function update(UpdateSettingsRequest $request, SettingsGroups $groups, UpdateSettingsGroup $update, string $group): JsonResponse
    {
        $groups->definitions($group);
        $ifMatch = trim((string) $request->headers->get('If-Match'));
        if ($ifMatch === '') {
            throw new PreconditionRequired('IF_MATCH_REQUIRED', 'Send the If-Match header with the ETag you last read.');
        }
        /** @var array<string, mixed> $values */
        $values = $request->input('values');

        return self::groupResponse($update->handle($group, $values, $ifMatch));
    }

    public static function groupResponse(SettingsGroupView $view): JsonResponse
    {
        return new JsonResponse(
            ['data' => ['group' => $view->group, 'values' => (object) $view->values], 'meta' => ['etag' => $view->etag]],
            200,
            ['ETag' => $view->etag],
            JSON_UNESCAPED_SLASHES,
        );
    }

    /** @return array<string, mixed> */
    private static function describe(SettingDefinition $d): array
    {
        return [
            'key' => $d->key,
            'type' => strtolower($d->type->name),
            'min' => $d->min,
            'max' => $d->max,
            'allowed' => $d->allowed,
            'default' => $d->default,
            'read_only' => $d->readOnly,
        ];
    }
}
