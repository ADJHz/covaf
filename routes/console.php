<?php

use Illuminate\Foundation\DevCommands;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

DevCommands::artisan(
    'queue:listen billing --queue='.escapeshellarg((string) config('queue.connections.billing.queue')).' --tries=2 --timeout=900',
    'billing-imports',
);
