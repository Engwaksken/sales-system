<?php

namespace App\Observers;

use App\Models\AccountingIntegration;
use App\Models\AccountingJournal;
use App\Services\AccountingSync\AccountingSyncService;
use Throwable;

/**
 * Sends new journals to connected accounting software straight after the
 * response, so the sale or payment is never slowed down or blocked by it
 * (no queue worker needed). The accounting:sync command catches up anything
 * that failed.
 */
class AccountingJournalObserver
{
    public function created(AccountingJournal $journal): void
    {
        $this->afterResponse(function (AccountingSyncService $sync) use ($journal) {
            foreach (AccountingIntegration::autoSyncing() as $integration) {
                $fresh = AccountingJournal::find($journal->id);
                if ($fresh) {
                    $sync->push($integration, $fresh);
                }
            }
        });
    }

    public function deleted(AccountingJournal $journal): void
    {
        try {
            app(AccountingSyncService::class)->journalDeleted($journal);
        } catch (Throwable $e) {
            report($e);

            return;
        }

        $this->afterResponse(function (AccountingSyncService $sync) {
            foreach (AccountingIntegration::autoSyncing() as $integration) {
                $sync->sync($integration, 20);
            }
        });
    }

    protected function afterResponse(callable $work): void
    {
        try {
            if (! AccountingIntegration::query()->where('is_enabled', true)->where('auto_sync', true)->exists()) {
                return;
            }
        } catch (Throwable) {
            return; // Tables not migrated yet.
        }

        app()->terminating(function () use ($work) {
            try {
                $work(app(AccountingSyncService::class));
            } catch (Throwable $e) {
                report($e);
            }
        });
    }
}
