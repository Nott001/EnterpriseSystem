<?php

declare(strict_types=1);

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Payroll\Tests\Feature\Support\PayrollApi;
use Tests\Support\SignsIn;

uses(SignsIn::class, PayrollApi::class);

pest()->group('control:LOG-04');

it('keeps payroll amounts out of application logs, through the workflow and its errors (acceptance 9)', function (): void {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged): void {
        $logged[] = $e->message.' '.json_encode($e->context, JSON_PARTIAL_OUTPUT_ON_ERROR);
    });

    $this->signInAs(['PAYROLL_OFFICER']);
    $run = $this->submittedRun();
    $entry = $this->entryOf($run['id'], $this->payrollAna->ulid);
    $this->patchEntry($run['id'], $entry, ['basic_hours_x100' => 1])->assertStatus(409);
    $this->postJson('/api/v1/payroll/preview', ['rule_set_id' => $run['rule_set']['id'], 'inputs' => ['basic_rate_centavos' => 987_654_321]])->assertStatus(422);
    $this->approveAndRelease($run['id'], $this->makeUser(['PAYROLL_APPROVER']));

    $figures = DB::table('pay_entries')->get(['gross_centavos', 'net_centavos', 'tax_centavos', 'basic_rate_centavos'])
        ->flatMap(fn ($e) => array_values((array) $e))->filter(fn ($v) => (int) $v > 999)->map(fn ($v) => (string) $v)
        ->push('987654321')->unique()->values()->all();
    expect($figures)->not->toBeEmpty();
    foreach ($logged as $line) {
        foreach ($figures as $figure) {
            expect(str_contains($line, $figure))->toBeFalse("A log line contains the pay figure {$figure}.");
        }
    }
});
