<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class RunSpecificMigration extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'migrate:specific {name}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Run a specific migration';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $name = $this->argument('name');
        $path = database_path('migrations/' . $name . '.php');

        $this->call('migrate', [
            '--path' => $path,
            '--realpath' => true,
        ]);

        $this->info('Migration ' . $name . ' has been executed successfully.');
    }
}
