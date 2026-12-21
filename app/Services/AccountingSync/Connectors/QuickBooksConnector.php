<?php

namespace App\Services\AccountingSync\Connectors;

use App\Services\AccountingSync\AccountingSyncException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * QuickBooks Online (Intuit Accounting API v3). Journals become JournalEntry
 * records; QuickBooks requires a customer on any line that posts to an
 * Accounts Receivable account, so one is found or created by name.
 */
class QuickBooksConnector extends OAuthConnector
{
    public const AUTH_URL = 'https://appcenter.intuit.com/connect/oauth2';

    public const TOKEN_URL = 'https://oauth.platform.intuit.com/oauth2/v1/tokens/bearer';

    public const MINOR_VERSION = 75;

    protected function tokenUrl(): string
    {
        return self::TOKEN_URL;
    }

    protected function sendsClientCredentialsAsBasicAuth(): bool
    {
        return true;
    }

    public function authorizationUrl(string $state, string $redirectUri): string
    {
        return self::AUTH_URL.'?'.http_build_query([
            'client_id' => $this->integration->client_id,
            'response_type' => 'code',
            'scope' => 'com.intuit.quickbooks.accounting',
            'redirect_uri' => $redirectUri,
            'state' => $state,
        ]);
    }

    public function completeAuthorization(Request $request, string $redirectUri): void
    {
        $realmId = (string) $request->query('realmId', '');
        if ($realmId === '') {
            throw new AccountingSyncException('QuickBooks did not say which company was chosen. Connect again and pick a company.');
        }

        $this->exchangeCode((string) $request->query('code'), $redirectUri);
        $this->integration->company_id = $realmId;
        $this->integration->company_name = $this->testConnection();
        $this->integration->save();
    }

    protected function baseUrl(): string
    {
        $host = $this->integration->environment === 'sandbox'
            ? 'https://sandbox-quickbooks.api.intuit.com'
            : 'https://quickbooks.api.intuit.com';

        return $host.'/v3/company/'.rawurlencode((string) $this->integration->company_id);
    }

    protected function api(): PendingRequest
    {
        return Http::withToken($this->accessToken())
            ->acceptJson()
            ->asJson()
            ->timeout(30)
            ->baseUrl($this->baseUrl())
            ->withQueryParameters(['minorversion' => self::MINOR_VERSION]);
    }

    protected function errorMessage(Response $response): string
    {
        $error = $response->json('Fault.Error.0') ?? $response->json('fault.error.0') ?? [];
        $text = trim(($error['Message'] ?? $error['message'] ?? '').' '.($error['Detail'] ?? $error['detail'] ?? ''));

        return 'QuickBooks: '.($text !== '' ? $text : 'request failed (HTTP '.$response->status().')');
    }

    protected function query(string $sql): array
    {
        return $this->check($this->api()->get('/query', ['query' => $sql]))['QueryResponse'] ?? [];
    }

    public function testConnection(): string
    {
        $realm = rawurlencode((string) $this->integration->company_id);
        $body = $this->check($this->api()->get('/companyinfo/'.$realm));

        return (string) ($body['CompanyInfo']['CompanyName'] ?? 'QuickBooks company');
    }

    public function fetchAccounts(): array
    {
        $accounts = [];
        $start = 1;

        do {
            $page = $this->query("select * from Account where Active = true startposition {$start} maxresults 1000")['Account'] ?? [];
            foreach ($page as $account) {
                $accounts[] = [
                    'id' => (string) $account['Id'],
                    'name' => (string) ($account['FullyQualifiedName'] ?? $account['Name']),
                    'code' => (string) ($account['AcctNum'] ?? ''),
                    'type' => (string) ($account['AccountType'] ?? ''),
                ];
            }
            $start += 1000;
        } while (count($page) === 1000);

        return $accounts;
    }

    public function pushJournal(array $journal): string
    {
        $customerRef = null;
        $lines = [];

        foreach ($journal['lines'] as $line) {
            $isDebit = $line['debit'] > 0;
            $detail = [
                'PostingType' => $isDebit ? 'Debit' : 'Credit',
                'AccountRef' => ['value' => $line['account_id']],
            ];

            if (($line['account_type'] ?? '') === 'Accounts Receivable') {
                $customerRef ??= $this->customerId($journal['customer'] ?: 'Walk-in Customer');
                $detail['Entity'] = ['Type' => 'Customer', 'EntityRef' => ['value' => $customerRef]];
            }

            $lines[] = [
                'Description' => mb_substr((string) $line['description'], 0, 4000),
                'Amount' => (float) self::amount($isDebit ? $line['debit'] : $line['credit']),
                'DetailType' => 'JournalEntryLineDetail',
                'JournalEntryLineDetail' => $detail,
            ];
        }

        $body = $this->check($this->api()->post('/journalentry', [
            'TxnDate' => $journal['date'],
            'DocNumber' => mb_substr((string) $journal['number'], 0, 21),
            'PrivateNote' => mb_substr(trim($journal['memo'].' '.($journal['reference'] ? '('.$journal['reference'].')' : '')), 0, 4000),
            'Line' => $lines,
        ]));

        return (string) ($body['JournalEntry']['Id'] ?? throw new AccountingSyncException('QuickBooks did not return the new journal entry.'));
    }

    protected function customerId(string $name): string
    {
        $name = mb_substr(trim($name), 0, 100);
        $escaped = str_replace(['\\', "'"], ['\\\\', "\\'"], $name);
        $found = $this->query("select Id from Customer where DisplayName = '{$escaped}'")['Customer'][0]['Id'] ?? null;

        if ($found) {
            return (string) $found;
        }

        $created = $this->check($this->api()->post('/customer', ['DisplayName' => $name]));

        return (string) ($created['Customer']['Id'] ?? throw new AccountingSyncException('QuickBooks did not create the customer '.$name.'.'));
    }
}
