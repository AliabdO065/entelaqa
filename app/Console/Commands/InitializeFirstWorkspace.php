<?php

namespace App\Console\Commands;

use App\Actions\InitializeFirstWorkspace as InitializeWorkspace;
use App\Models\PlatformAdmin;
use App\Support\AccountPasswords;
use Illuminate\Console\Command;

class InitializeFirstWorkspace extends Command
{
    protected $signature = 'workspace:initialize-first {--admin= : Existing platform administrator ID}';

    protected $description = 'Initialize the configured featured workspace with an independent owner account and a one-time password';

    public function handle(InitializeWorkspace $initialize): int
    {
        $query = PlatformAdmin::query();
        if ($this->option('admin') !== null) {
            $query->whereKey($this->option('admin'));
        }
        if ($query->count() !== 1) {
            $this->error('Select one existing administrator with --admin=ID.');

            return self::FAILURE;
        }
        $admin = $query->firstOrFail();
        $password = AccountPasswords::generate();
        $tenant = $initialize->handle($admin, $password);
        $this->info('Workspace initialized: /'.$tenant->slug.'/login');
        $this->line('Owner mobile: '.$admin->mobile);
        $this->line('Owner username: '.$tenant->owner->username);
        // Operator-only console response. Never persist, flash, or log this temporary plaintext.
        $this->line('Temporary owner password (shown once): '.$password);
        $this->line('The owner must change this password on first login. Administrator credentials were not changed.');

        return self::SUCCESS;
    }
}
