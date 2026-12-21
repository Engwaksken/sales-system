<?php

namespace App\Services\AccountingSync\Connectors;

use App\Services\AccountingSync\AccountingSyncException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Sage Accounting (Sage Business Cloud Accounting, API v3.1). Journals become
 * Sage journals. Sage does not allow journals on control accounts (Debtors,
 * Creditors, VAT control), so those must be mapped to a clearing account.
 */
class SageConnector extends OAuthConnector
{
    public const AUTH_URL = 'https://www.sageone.com/oauth2/auth/central';

    public const TOKEN_URL = 'https://oauth.accounting.sage.com/token';

    public const API_URL = 'https://api.accounting.sage.com/v3.1';

    protected function tokenUrl(): string
    {
        return self::TOKEN_URL;
    }

    public function authorizationUrl(string $state, string $redirectUri): string
    {
        return self::AUTH_URL.'?'.http_build_query([
            'filter' => 'apiv3.1',
            'response_type' => 'code',
            'client_id' => $this->integration->client_id,
            'redirect_uri' => $redirectUri,
            'scope' => 'full_access',
            'state' => $state,
        ]);
    }

    public function completeAuthorization(Request $request, string $redirectUri): void
    {
        $this->exchangeCode((string) $request->query('code'), $redirectUri);

        $businesses = $this->check($this->api()->get('/businesses'));
        $businesses = $businesses['$items'] ?? $businesses;
        if (! is_array($businesses) || $businesses === []) {
            throw new AccountingSyncException('Sage has no business for this sign-in. Set one up in Sage Accounting, then connect again.');
        }

        $chosen = array_values($businesses)[0];
        $this->integration->company_id = (string) $chosen['id'];
        $this->integration->company_name = (string) ($chosen['name'] ?? $chosen['displayed_as'] ?? 'Sage business');
        $this->integration->save();
    }

    protected function api(): PendingRequest
    {
        $headers = filled($this->integration->company_id) ? ['X-Business' => (string) $this->integration->company_id] : [];

        return Http::withToken($this->accessToken())
            ->withHeaders($headers)
            ->acceptJson()
            ->asJson()
            ->timeout(30)
            ->baseUrl(self::API_URL);
    }

    protected function errorMessage(Response $response): string
    {
        $errors = collect($response->json() ?? [])
            ->filter(fn ($error) => is_array($error) && isset($error['$message']))
            ->map(fn ($error) => trim($error['$message'].(! empty($error['$source']) ? ' ('.$error['$source'].')' : '')))
            ->implode(' ');

        return 'Sage: '.($errors !== '' ? $errors : 'request failed (HTTP '.$response->status().')');
    }

    public function testConnection(): string
    {
        $body = $this->check($this->api()->get('/businesses/'.rawurlencode((string) $this->integration->company_id)));

        return (string) ($body['name'] ?? $body['displayed_as'] ?? 'Sage business');
    }

    public function fetchAccounts(): array
    {
        $accounts = [];
        $page = 1;

        do {
            $body = $this->check($this->api()->get('/ledger_accounts', [
                'visible_in' => 'journals',
                'items_per_page' => 200,
                'page' => $page,
                'attributes' => 'nominal_code,ledger_account_type,name',
            ]));
            foreach ($body['$items'] ?? [] as $account) {
                $accounts[] = [
                    'id' => (string) $account['id'],
                    'name' => (string) ($account['name'] ?? $account['displayed_as']),
                    'code' => (string) ($account['nominal_code'] ?? ''),
                    'type' => (string) ($account['ledger_account_type']['displayed_as'] ?? $account['ledger_account_type']['id'] ?? ''),
                ];
            }
            $page++;
        } while (! empty($body['$next']) && $page < 50);

        return $accounts;
    }

    public function pushJournal(array $journal): string
    {
        $lines = array_map(fn (array $line) => [
            'ledger_account_id' => $line['account_id'],
            'debit' => (float) self::amount($line['debit']),
            'credit' => (float) self::amount($line['credit']),
            'details' => mb_substr((string) $line['description'], 0, 255),
        ], $journal['lines']);

        $body = $this->check($this->api()->post('/journals', [
            'journal' => [
                'date' => $journal['date'],
                'reference' => mb_substr((string) ($journal['reference'] ?: $journal['number']), 0, 25),
                'description' => mb_substr($journal['memo'].' ['.$journal['number'].']', 0, 200),
                'journal_lines' => $lines,
            ],
        ]));

        return (string) ($body['id'] ?? throw new AccountingSyncException('Sage did not return the new journal.'));
    }
}
