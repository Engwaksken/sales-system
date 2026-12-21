<?php

namespace App\Console\Commands;

use App\Models\AccountingIntegration;
use App\Services\AccountingSync\AccountingSyncService;
use Illuminate\Console\Command;

/**
 * Catch-up for the accounting software links: sends journals that were not
 * sent straight away (the outside service was down, an account was not yet
 * mapped, ...). Scheduled every ten minutes in routes/console.php.
 */
class SyncAccountingSoftware extends Command
{
    protected $signature = 'accounting:sync {provider? : quickbooks, zoho, sage or tally} {--limit=200 : Most journals to send per product}';

    protected $description = 'Send unsent sales, payment and expense journals to the connected accounting software';

    public function handle(AccountingSyncService $sync): int
    {
        $integrations = AccountingIntegration::query()
            ->where('is_enabled', true)
            ->when($this->argument('provider'), fn ($q, $provider) => $q->where('provider', $provider))
            ->get()
            ->filter(fn (AccountingIntegration $integration) => $integration->isConnected());

        if ($integrations->isEmpty()) {
            $this->info('No accounting software is connected and enabled.');

            return self::SUCCESS;
        }

        foreach ($integrations as $integration) {
            [$sent, $failed] = $sync->sync($integration, max(1, (int) $this->option('limit')));
            $this->line("{$integration->label()}: {$sent} sent, {$failed} failed.");
        }

        return self::SUCCESS;
    }
}
