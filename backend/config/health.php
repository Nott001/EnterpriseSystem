<?php

declare(strict_types=1);

/*
| Readiness endpoint (02 §8). /api/v1/health/ready answers only localhost and these monitoring IPs.
*/
return [
    'monitor_ips' => array_values(array_filter(array_map(
        trim(...),
        explode(',', (string) env('HEALTH_MONITOR_IPS', '')),
    ))),

    'storage_disk' => 's3',

    // Object key probed with exists(); it need not exist, the call only has to succeed.
    'storage_probe' => 'healthcheck',
];
