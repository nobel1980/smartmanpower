<?php

namespace App\Console\Commands;

use App\Domain\Platform\Actions\GeneratePlatformInvoice;
use App\Domain\Platform\Models\Tenant;
use Illuminate\Console\Command;

final class GeneratePlatformInvoicesCommand extends Command
{
    protected $signature = 'platform:generate-invoices {--month= : Billing period month (YYYY-MM)}';

    protected $description = 'Generate monthly platform subscription invoices for active agencies (separate from tenant accounting).';

    public function handle(GeneratePlatformInvoice $generateInvoice): int
    {
        $monthOption = $this->option('month');
        $month = is_string($monthOption) && trim($monthOption) !== ''
            ? trim($monthOption)
            : now()->format('Y-m');

        $tenants = Tenant::query()
            ->where('status', Tenant::STATUS_ACTIVE)
            ->whereHas('activeSubscription')
            ->get();

        $generated = 0;
        foreach ($tenants as $tenant) {
            $generateInvoice->execute($tenant, $month);
            $generated++;
        }

        $this->info("Processed {$generated} active agency invoice(s) for {$month}.");

        return self::SUCCESS;
    }
}
