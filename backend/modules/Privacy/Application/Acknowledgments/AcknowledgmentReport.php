<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\Acknowledgments;

use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\AccessReviewSource;
use Modules\Privacy\Application\Consents\ConsentList;

/** GET /privacy/acknowledgments (spec 12 §2.1 item 5, ADR 037 item 20): who acknowledged a notice version. */
final readonly class AcknowledgmentReport
{
    public function __construct(private AccessReviewSource $users) {}

    /** @return list<array{user_id: string, username: string, display_name: string, status: string, acknowledged_at: ?string}> */
    public function forVersion(int $version): array
    {
        /** @var array<string, string> $acknowledged */
        $acknowledged = DB::table('prv_acknowledgments')->where('notice_version', $version)->pluck('acknowledged_at', 'user_ulid')->all();
        $rows = [];
        foreach ($this->users->snapshot() as $user) {
            if ($user['status'] !== 'active') {
                continue;
            }
            $at = $acknowledged[$user['user_ulid']] ?? null;
            $rows[] = [
                'user_id' => $user['user_ulid'],
                'username' => $user['username'],
                'display_name' => $user['display_name'],
                'status' => $at === null ? 'pending' : 'acknowledged',
                'acknowledged_at' => $at === null ? null : ConsentList::iso($at),
            ];
        }
        usort($rows, fn (array $a, array $b) => [$a['status'] === 'acknowledged', $a['display_name']] <=> [$b['status'] === 'acknowledged', $b['display_name']]);

        return $rows;
    }
}
