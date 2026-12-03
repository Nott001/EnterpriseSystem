<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

// 18:00 UTC = 02:00 in Manila: nightly purge of idempotency keys past their 24-hour window (02 §5).
Schedule::command('idempotency:purge')->dailyAt('18:00');

// Reporting (spec 11, ADR 035). Times are Manila: the business day ends at midnight there.
Schedule::command('reporting:headcount-snapshot')->dailyAt('00:05')->timezone('Asia/Manila');
Schedule::command('reporting:reconcile')->dailyAt('01:00')->timezone('Asia/Manila');
Schedule::command('reporting:purge-exports')->hourly();
