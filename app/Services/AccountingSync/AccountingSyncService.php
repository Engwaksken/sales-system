<?php

namespace App\Services\AccountingSync;

use App\Models\AccountingIntegration;
use App\Models\AccountingJournal;
use App\Models\AccountingSyncLog;
use App\Models\ChartOfAccount;
use App\Models\Payment;
use App\Models\Sale;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Sends this system's double-entry journals (posted for every sale, payment
 * and expense by JournalPostingService) to the connected accounting software,
 * so the accounting team does not key them in again.
 *
 * Each journal is sent once per product: a sync log row (unique per product,
 * journal and action) records it, and a cache lock stops the after-response
 * push and the scheduled catch-up from sending the same journal together.
 * When a sent journal is deleted here (e.g. a payment is removed), a reversing
 * journal is sent so the outside books still match.
 */
class AccountingSyncService
{
    /** The journal in a product-neutral form, with this system's account codes. */
    public function payload(AccountingJournal $journal): ?array
    {
        $journal->loadMissing('journal_entries');
        if ($journal->journal_entries->isEmpty()) {
            return null;
        }

        $names = ChartOfAccount::query()
            ->whereIn('account_code', $journal->journal_entries->pluck('account_code'))
            ->pluck('account_name', 'account_code');

        return [
            'number' => (string) $journal->journal_no,
            'date' => ($journal->journal_date ?? $journal->created_at ?? now())->format('Y-m-d'),
            'reference' => (string) ($journal->reference_no ?? ''),
            'memo' => (string) $journal->description,
            'customer' => $this->customerName($journal),
            'lines' => $journal->journal_entries->map(fn ($entry) => [
                'code' => (string) $entry->account_code,
                'account_label' => $names[$entry->account_code] ?? null,
                'debit' => round((float) $entry->debit, 2),
                'credit' => round((float) $entry->credit, 2),
                'description' => (string) ($entry->description ?: $journal->description),
            ])->filter(fn ($line) => $line['debit'] > 0 || $line['credit'] > 0)->values()->all(),
        ];
    }

    protected function customerName(AccountingJournal $journal): ?string
    {
        try {
            $sale = match ($journal->reference_type) {
                'sale' => Sale::with('customer')->find($journal->reference_id),
                'payment' => Payment::with('sale.customer')->find($journal->reference_id)?->sale,
                default => null,
            };
        } catch (Throwable) {
            return null;
        }

        if (! $sale) {
            return null;
        }

        return $sale->customer?->name ?: 'Walk-in Customer';
    }

    /** Puts each line's outside account on it; fails listing every account still to map. */
    public function mapLines(AccountingIntegration $integration, array $payload): array
    {
        $missing = [];

        foreach ($payload['lines'] as $i => $line) {
            $mapped = $integration->mappedAccount($line['code']);
            if (! $mapped) {
                $missing[$line['code']] = trim($line['code'].' '.($line['account_label'] ?? ''));

                continue;
            }
            $payload['lines'][$i]['account_id'] = (string) $mapped['id'];
            $payload['lines'][$i]['account_name'] = (string) ($mapped['name'] ?? $mapped['id']);
            $payload['lines'][$i]['account_type'] = (string) ($mapped['type'] ?? '');
        }

        if ($missing !== []) {
            throw new AccountingSyncException('Map these accounts to '.$integration->label().' accounts first: '.implode(', ', $missing).'.');
        }

        $debits = round(array_sum(array_column($payload['lines'], 'debit')), 2);
        $credits = round(array_sum(array_column($payload['lines'], 'credit')), 2);
        if ($payload['lines'] === [] || abs($debits - $credits) > 0.005) {
            throw new AccountingSyncException("Journal {$payload['number']} does not balance (debits {$debits}, credits {$credits}); fix it under Accounting Journals.");
        }

        return $payload;
    }

    /** Journals not yet sent to this product, oldest first. */
    public function pendingJournals(AccountingIntegration $integration, int $limit = 100): Collection
    {
        return AccountingJournal::query()
            ->where('is_posted', true)
            ->whereHas('journal_entries')
            ->when($integration->sync_from, fn ($q) => $q->whereDate('journal_date', '>=', $integration->sync_from))
            ->whereNotExists(function ($q) use ($integration) {
                $q->selectRaw('1')->from('accounting_sync_logs')
                    ->whereColumn('accounting_sync_logs.journal_id', 'accounting_journals.id')
                    ->where('accounting_sync_logs.provider', $integration->provider)
                    ->where('accounting_sync_logs.action', 'push')
                    ->where(fn ($w) => $w->whereIn('status', ['synced', 'cancelled'])
                        ->orWhere('attempts', '>=', AccountingSyncLog::MAX_ATTEMPTS));
            })
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    /** Sends one journal; safe to call more than once. */
    public function push(AccountingIntegration $integration, AccountingJournal $journal): ?AccountingSyncLog
    {
        if ($integration->sync_from && $journal->journal_date && $journal->journal_date->lt($integration->sync_from)) {
            return null;
        }

        return $this->locked($integration, $journal->id, 'push', function (AccountingSyncLog $log) use ($integration, $journal) {
            $payload = $this->payload($journal);
            if ($payload === null) {
                return null;
            }
            $log->payload = $payload;

            return $this->send($integration, $log, $payload);
        });
    }

    /** Sends everything waiting for this product. Returns [sent, failed]. */
    public function sync(AccountingIntegration $integration, int $limit = 100): array
    {
        $sent = $failed = 0;

        foreach ($this->pendingJournals($integration, $limit) as $journal) {
            $log = $this->push($integration, $journal);
            if ($log?->status === 'synced') {
                $sent++;
            } elseif ($log?->status === 'failed') {
                $failed++;
            }
        }

        $reversals = AccountingSyncLog::query()
            ->where('provider', $integration->provider)
            ->where('action', 'reverse')
            ->whereIn('status', ['pending', 'failed'])
            ->where('attempts', '<', AccountingSyncLog::MAX_ATTEMPTS)
            ->orderBy('id')->limit($limit)->get();

        foreach ($reversals as $reversal) {
            $log = $this->sendReversal($integration, $reversal);
            if ($log?->status === 'synced') {
                $sent++;
            } elseif ($log?->status === 'failed') {
                $failed++;
            }
        }

        return [$sent, $failed];
    }

    /** When a journal that was already sent is deleted here, queue a reversing journal for each product. */
    public function journalDeleted(AccountingJournal $journal): void
    {
        $logs = AccountingSyncLog::query()->where('journal_id', $journal->id)->where('action', 'push')->get();

        foreach ($logs as $log) {
            if ($log->status !== 'synced') {
                $log->update(['status' => 'cancelled', 'message' => 'Journal was deleted before it was sent.']);

                continue;
            }

            $original = $log->payload ?? [];
            if (empty($original['lines'])) {
                continue;
            }

            AccountingSyncLog::query()->firstOrCreate(
                ['provider' => $log->provider, 'journal_id' => $journal->id, 'action' => 'reverse'],
                ['status' => 'pending', 'payload' => [
                    'number' => 'R-'.$original['number'],
                    'date' => now()->format('Y-m-d'),
                    'reference' => $original['reference'] ?? '',
                    'memo' => 'Reversal of '.$original['number'].': '.($original['memo'] ?? ''),
                    'customer' => $original['customer'] ?? null,
                    'lines' => array_map(fn ($line) => array_merge($line, [
                        'debit' => $line['credit'],
                        'credit' => $line['debit'],
                        'description' => 'Reversal: '.$line['description'],
                    ]), $original['lines']),
                ]]
            );
        }
    }

    public function sendReversal(AccountingIntegration $integration, AccountingSyncLog $reversal): ?AccountingSyncLog
    {
        return $this->locked($integration, $reversal->journal_id, 'reverse',
            fn (AccountingSyncLog $log) => $this->send($integration, $log, $log->payload ?? []));
    }

    /** Runs $work on the journal's log row unless it is already sent or being sent. */
    protected function locked(AccountingIntegration $integration, int $journalId, string $action, callable $work): ?AccountingSyncLog
    {
        $lock = Cache::lock("accounting-sync:{$integration->provider}:{$journalId}:{$action}", 120);
        if (! $lock->get()) {
            return null;
        }

        try {
            $log = AccountingSyncLog::query()->firstOrNew([
                'provider' => $integration->provider, 'journal_id' => $journalId, 'action' => $action,
            ]);

            if (in_array($log->status, ['synced', 'cancelled'], true)) {
                return $log;
            }

            return $work($log);
        } finally {
            $lock->release();
        }
    }

    protected function send(AccountingIntegration $integration, AccountingSyncLog $log, array $payload): AccountingSyncLog
    {
        $log->attempts = (int) $log->attempts + 1;

        try {
            $externalId = $integration->connector()->pushJournal($this->mapLines($integration, $payload));
            $log->fill(['status' => 'synced', 'external_id' => $externalId, 'message' => null, 'synced_at' => now()])->save();
            $integration->forceFill(['last_synced_at' => now(), 'last_error' => null])->save();
        } catch (Throwable $e) {
            $message = $e instanceof AccountingSyncException ? $e->getMessage() : $integration->label().': '.$e->getMessage();
            $log->fill(['status' => 'failed', 'message' => mb_substr($message, 0, 2000)])->save();
            $integration->forceFill(['last_error' => mb_substr($message, 0, 2000)])->save();
            if (! $e instanceof AccountingSyncException) {
                report($e);
            }
        }

        return $log;
    }

    /** Marks journals as sent in a downloaded Tally file, so they are not sent again. */
    public function markExported(AccountingIntegration $integration, Collection $journals, array $payloads): void
    {
        foreach ($journals as $journal) {
            AccountingSyncLog::query()->updateOrCreate(
                ['provider' => $integration->provider, 'journal_id' => $journal->id, 'action' => 'push'],
                ['status' => 'synced', 'external_id' => 'file', 'message' => 'Included in a downloaded Tally file.',
                    'payload' => $payloads[$journal->id] ?? null, 'synced_at' => now()]
            );
        }

        $integration->forceFill(['last_synced_at' => now()])->save();
    }
}
