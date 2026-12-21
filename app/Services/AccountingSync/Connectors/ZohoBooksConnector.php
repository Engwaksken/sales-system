<?php

namespace App\Services\AccountingSync\Connectors;

use App\Models\AccountingIntegration;
use App\Services\AccountingSync\AccountingSyncException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Zoho Books (API v3). Journals become manual journals; lines on an Accounts
 * Receivable account carry the customer, found or created by name.
 */
class ZohoBooksConnector extends OAuthConnector
{
    public const SCOPE = 'ZohoBooks.fullaccess.all';

    protected function region(): string
    {
        $region = (string) ($this->integration->region ?: 'com');

        return array_key_exists($region, AccountingIntegration::ZOHO_REGIONS) ? $region : 'com';
    }

    protected function accountsUrl(): string
    {
        return $this->region() === 'ca' ? 'https://accounts.zohocloud.ca' : 'https://accounts.zoho.'.$this->region();
    }

    protected function apiUrl(): string
    {
        return 'https://www.zohoapis.'.$this->region().'/books/v3';
    }

    protected function tokenUrl(): string
    {
        return $this->accountsUrl().'/oauth/v2/token';
    }

    public function authorizationUrl(string $state, string $redirectUri): string
    {
        return $this->accountsUrl().'/oauth/v2/auth?'.http_build_query([
            'scope' => self::SCOPE,
            'client_id' => $this->integration->client_id,
            'response_type' => 'code',
            'redirect_uri' => $redirectUri,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);
    }

    public function completeAuthorization(Request $request, string $redirectUri): void
    {
        $this->exchangeCode((string) $request->query('code'), $redirectUri);

        $organizations = $this->check($this->api()->get('/organizations'))['organizations'] ?? [];
        if ($organizations === []) {
            throw new AccountingSyncException('Zoho Books has no organization for this sign-in. Create one in Zoho Books, then connect again.');
        }

        $chosen = collect($organizations)->firstWhere('is_default_org', true) ?? $organizations[0];
        $this->integration->company_id = (string) $chosen['organization_id'];
        $this->integration->company_name = (string) $chosen['name'];
        $this->integration->save();
    }

    protected function api(): PendingRequest
    {
        $request = Http::withHeaders(['Authorization' => 'Zoho-oauthtoken '.$this->accessToken()])
            ->acceptJson()
            ->asJson()
            ->timeout(30)
            ->baseUrl($this->apiUrl());

        return $request;
    }

    /** The organization every Books call (except listing organizations) is made for. */
    protected function org(): array
    {
        return ['organization_id' => (string) $this->integration->company_id];
    }

    protected function errorMessage(Response $response): string
    {
        $message = $response->json('message') ?: 'request failed (HTTP '.$response->status().')';

        return 'Zoho Books: '.$message;
    }

    /** Zoho answers some errors with HTTP 200 and a non-zero code. */
    protected function check(Response $response): array
    {
        $body = parent::check($response);
        if ((int) ($body['code'] ?? 0) !== 0) {
            throw new AccountingSyncException('Zoho Books: '.($body['message'] ?? 'request failed'));
        }

        return $body;
    }

    public function testConnection(): string
    {
        $organizations = $this->check($this->api()->get('/organizations'))['organizations'] ?? [];
        $match = collect($organizations)->firstWhere('organization_id', (string) $this->integration->company_id);

        if (! $match) {
            throw new AccountingSyncException('Zoho Books organization '.$this->integration->company_id.' was not found for this sign-in.');
        }

        return (string) $match['name'];
    }

    public function fetchAccounts(): array
    {
        $accounts = [];
        $page = 1;

        do {
            $body = $this->check($this->api()->get('/chartofaccounts', $this->org() + [
                'filter_by' => 'AccountType.Active', 'page' => $page, 'per_page' => 200,
            ]));
            foreach ($body['chartofaccounts'] ?? [] as $account) {
                $accounts[] = [
                    'id' => (string) $account['account_id'],
                    'name' => (string) $account['account_name'],
                    'code' => (string) ($account['account_code'] ?? ''),
                    'type' => (string) ($account['account_type'] ?? ''),
                ];
            }
            $page++;
        } while (($body['page_context']['has_more_page'] ?? false) && $page < 50);

        return $accounts;
    }

    public function pushJournal(array $journal): string
    {
        $customerId = null;
        $lines = [];

        foreach ($journal['lines'] as $line) {
            $isDebit = $line['debit'] > 0;
            $item = [
                'account_id' => $line['account_id'],
                'description' => mb_substr((string) $line['description'], 0, 500),
                'debit_or_credit' => $isDebit ? 'debit' : 'credit',
                'amount' => (float) self::amount($isDebit ? $line['debit'] : $line['credit']),
            ];

            if (($line['account_type'] ?? '') === 'accounts_receivable') {
                $customerId ??= $this->customerId($journal['customer'] ?: 'Walk-in Customer');
                $item['customer_id'] = $customerId;
            }

            $lines[] = $item;
        }

        $body = $this->check($this->api()->withQueryParameters($this->org())->post('/journals', [
            'journal_date' => $journal['date'],
            'reference_number' => mb_substr((string) ($journal['reference'] ?: $journal['number']), 0, 100),
            'notes' => mb_substr($journal['memo'].' ['.$journal['number'].']', 0, 500),
            'line_items' => $lines,
        ]));

        return (string) ($body['journal']['journal_id'] ?? throw new AccountingSyncException('Zoho Books did not return the new journal.'));
    }

    protected function customerId(string $name): string
    {
        $name = mb_substr(trim($name), 0, 200);
        $found = $this->check($this->api()->get('/contacts', $this->org() + ['contact_name' => $name, 'contact_type' => 'customer']))['contacts'][0]['contact_id'] ?? null;

        if ($found) {
            return (string) $found;
        }

        $created = $this->check($this->api()->withQueryParameters($this->org())->post('/contacts', [
            'contact_name' => $name,
            'contact_type' => 'customer',
        ]));

        return (string) ($created['contact']['contact_id'] ?? throw new AccountingSyncException('Zoho Books did not create the customer '.$name.'.'));
    }
}
