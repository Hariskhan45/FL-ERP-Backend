<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;

$columns = DB::select('SHOW COLUMNS FROM account_transactions');

echo "account_transactions table columns:\n";
foreach ($columns as $col) {
    echo "  - {$col->Field} ({$col->Type})\n";
}

echo "\n\nSample transaction:\n";
$sample = DB::table('account_transactions')->where('account_id', 52)->first();
if ($sample) {
    print_r($sample);
}
