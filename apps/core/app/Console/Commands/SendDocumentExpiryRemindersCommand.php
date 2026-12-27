<?php

namespace App\Console\Commands;

use App\Domain\Platform\Models\Tenant;
use App\Domain\Recruitment\Jobs\SendTenantDocumentExpiryRemindersJob;
use Illuminate\Console\Command;

final class SendDocumentExpiryRemindersCommand extends Command
{
    protected $signature = 'documents:send-expiry-reminders';

    protected $description = 'Dispatch tenant-isolated candidate document expiry reminder jobs for all active agencies.';

    public function handle(): int
    {
        $tenants = Tenant::query()
            ->where('status', Tenant::STATUS_ACTIVE)
            ->orderBy('slug')
            ->get(['id', 'slug']);

        foreach ($tenants as $tenant) {
            SendTenantDocumentExpiryRemindersJob::dispatch($tenant->id);
        }

        $this->info("Dispatched expiry reminder jobs for {$tenants->count()} active tenant(s).");

        return self::SUCCESS;
    }
}
