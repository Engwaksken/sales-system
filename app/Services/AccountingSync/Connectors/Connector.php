<?php

namespace App\Services\AccountingSync\Connectors;

use App\Models\AccountingIntegration;
use App\Services\AccountingSync\AccountingSyncException;
use Illuminate\Http\Request;

/**
 * One outside accounting product. Every connector sends the same thing: a
 * balanced journal whose lines already carry the outside account (see
 * AccountingSyncService::mapLines):
 *
 *   [
 *     'number' => 'SJ-12-20261221093015', 'date' => '2026-12-21',
 *     'reference' => 'INV-20261221-001', 'memo' => 'Sale #12', 'customer' => 'Jane Akello' | null,
 *     'lines' => [[ 'code' => '1100', 'account_id' => '35', 'account_name' => 'Debtors',
 *                   'account_type' => 'Accounts Receivable', 'debit' => 1000.0, 'credit' => 0.0,
 *                   'description' => '...' ], ...],
 *   ]
 */
abstract class Connector
{
    public function __construct(protected AccountingIntegration $integration) {}

    /** Where to send the admin to sign in and approve access. */
    public function authorizationUrl(string $state, string $redirectUri): string
    {
        throw new AccountingSyncException($this->integration->label().' does not use sign-in.');
    }

    /** Swaps the code from the sign-in redirect for tokens and picks the company. */
    public function completeAuthorization(Request $request, string $redirectUri): void
    {
        throw new AccountingSyncException($this->integration->label().' does not use sign-in.');
    }

    /** Checks the connection works; returns the company name it reaches. */
    abstract public function testConnection(): string;

    /** The outside chart of accounts: list of ['id', 'name', 'code', 'type']. */
    abstract public function fetchAccounts(): array;

    /** Creates the journal in the outside product; returns its id there. */
    abstract public function pushJournal(array $journal): string;

    protected static function amount(float $value): string
    {
        return number_format(round($value, 2), 2, '.', '');
    }
}
