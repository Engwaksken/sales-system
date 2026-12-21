<?php

namespace App\Http\Controllers;

use App\Models\AccountingIntegration;
use App\Models\AccountingJournal;
use App\Models\AccountingSyncLog;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Services\AccountingSync\AccountingSyncException;
use App\Services\AccountingSync\AccountingSyncService;
use App\Services\AccountingSync\Connectors\TallyConnector;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Settings > Accounting software: the super admin links QuickBooks Online,
 * Zoho Books, Sage Accounting or Tally, maps this system's chart of accounts
 * to theirs, and from then on every sales, payment and expense journal is sent
 * there automatically.
 */
class AccountingIntegrationsController extends Controller
{
    public function index(): View
    {
        $integrations = AccountingIntegration::query()->get()->keyBy('provider');

        return view('accounting_integrations.index', [
            'providers' => AccountingIntegration::PROVIDERS,
            'integrations' => $integrations,
            'counts' => $this->counts(),
        ]);
    }

    public function edit(string $provider): View
    {
        $integration = AccountingIntegration::for($provider);

        $usedCodes = JournalEntry::query()->distinct()->pluck('account_code')->all();
        $accounts = ChartOfAccount::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('account_code', $usedCodes))
            ->orderBy('account_code')->get();

        return view('accounting_integrations.edit', [
            'provider' => $provider,
            'meta' => AccountingIntegration::PROVIDERS[$provider],
            'integration' => $integration,
            'redirectUri' => $this->redirectUri($provider),
            'accounts' => $accounts,
            'usedCodes' => array_flip($usedCodes),
            'remoteAccounts' => collect($integration->remote_accounts ?? [])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'counts' => $this->counts()[$provider] ?? ['synced' => 0, 'failed' => 0],
            'waiting' => $integration->exists ? app(AccountingSyncService::class)->pendingJournals($integration, 1000)->count() : 0,
            'logs' => AccountingSyncLog::query()->with('journal')->where('provider', $provider)->latest('updated_at')->limit(25)->get(),
        ]);
    }

    public function update(Request $request, string $provider): RedirectResponse
    {
        $integration = AccountingIntegration::for($provider);

        $validated = $request->validate([
            'client_id' => ['nullable', 'string', 'max:255'],
            'client_secret' => ['nullable', 'string', 'max:500'],
            'environment' => ['nullable', Rule::in(['sandbox', 'production'])],
            'region' => ['nullable', Rule::in(array_keys(AccountingIntegration::ZOHO_REGIONS))],
            'host' => ['nullable', 'url:http,https', 'max:255'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'company_id' => ['nullable', 'string', 'max:255'],
            'sync_from' => ['nullable', 'date'],
        ]);

        $integration->provider = $provider;
        $integration->is_enabled = $request->boolean('is_enabled');
        $integration->auto_sync = $request->boolean('auto_sync');
        $integration->sync_from = $validated['sync_from'] ?? null;

        if ($integration->usesOAuth()) {
            $before = [$integration->client_id, $integration->environment, $integration->region];

            $integration->client_id = $validated['client_id'] ?? null;
            if (filled($validated['client_secret'] ?? null)) {
                $integration->client_secret = $validated['client_secret'];
            }
            if ($provider === 'quickbooks') {
                $integration->environment = $validated['environment'] ?? 'production';
            }
            if ($provider === 'zoho') {
                $integration->region = $validated['region'] ?? 'com';
            }
            if (in_array($provider, ['zoho', 'sage'], true) && $integration->isConnected() && filled($validated['company_id'] ?? null)) {
                $integration->company_id = $validated['company_id'];
            }

            // Tokens belong to one app and one data centre: changing either means signing in again.
            if ($before !== [$integration->client_id, $integration->environment, $integration->region]) {
                $this->forgetConnection($integration);
            }
        } else {
            $integration->host = $validated['host'] ?? null;
            $integration->company_name = $validated['company_name'] ?? null;
        }

        $integration->save();

        return redirect()->route('accounting-integrations.edit', $provider)
            ->with('status', $integration->label().' settings saved.');
    }

    public function connect(Request $request, string $provider): RedirectResponse
    {
        $integration = AccountingIntegration::for($provider);
        abort_unless($integration->usesOAuth(), 404);

        if (! $integration->exists || blank($integration->client_id) || blank($integration->client_secret)) {
            return back()->withErrors(['client_id' => 'Save the client ID and client secret first.']);
        }

        $state = Str::random(40);
        $request->session()->put('accounting_oauth', ['provider' => $provider, 'state' => $state]);

        return redirect()->away($integration->connector()->authorizationUrl($state, $this->redirectUri($provider)));
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        $expected = $request->session()->pull('accounting_oauth');
        $integration = AccountingIntegration::for($provider);
        $back = redirect()->route('accounting-integrations.edit', $provider);

        if (! $integration->exists || ! is_array($expected) || ($expected['provider'] ?? null) !== $provider
            || ! hash_equals((string) ($expected['state'] ?? ''), (string) $request->query('state'))) {
            return $back->withErrors(['connect' => 'That sign-in link has expired or did not start here. Choose Connect again.']);
        }

        if ($request->filled('error')) {
            return $back->withErrors(['connect' => $integration->label().' sign-in was cancelled: '.$request->query('error_description', $request->query('error'))]);
        }

        if (blank($request->query('code'))) {
            return $back->withErrors(['connect' => $integration->label().' did not send a sign-in code. Choose Connect again.']);
        }

        try {
            $integration->connector()->completeAuthorization($request, $this->redirectUri($provider));
            $integration->forceFill([
                'connected_at' => now(),
                'connected_by' => $request->user()->id,
                'last_error' => null,
                // Start from today so journals the team already keyed in by hand are not sent twice.
                'sync_from' => $integration->sync_from ?? now()->toDateString(),
            ])->save();
        } catch (Throwable $e) {
            return $back->withErrors(['connect' => $this->message($e)]);
        }

        $loaded = $this->loadAccounts($integration);

        return $back->with('status', 'Connected to '.$integration->company_name.'.'
            .($loaded ? ' Now match your accounts below.' : ''));
    }

    public function disconnect(string $provider): RedirectResponse
    {
        $integration = AccountingIntegration::for($provider);
        if ($integration->exists) {
            $this->forgetConnection($integration);
            $integration->is_enabled = false;
            $integration->save();
        }

        return redirect()->route('accounting-integrations.edit', $provider)
            ->with('status', $integration->label().' disconnected. Nothing more will be sent.');
    }

    public function test(string $provider): RedirectResponse
    {
        $integration = AccountingIntegration::for($provider);
        $back = redirect()->route('accounting-integrations.edit', $provider);

        try {
            $name = $integration->connector()->testConnection();
        } catch (Throwable $e) {
            return $back->withErrors(['connect' => $this->message($e)]);
        }

        return $back->with('status', 'Connection works: '.$name.'.');
    }

    public function refreshAccounts(string $provider): RedirectResponse
    {
        $integration = AccountingIntegration::for($provider);
        $back = redirect()->route('accounting-integrations.edit', $provider);

        try {
            $count = count($integration->connector()->fetchAccounts());
        } catch (Throwable $e) {
            return $back->withErrors(['connect' => $this->message($e)]);
        }

        $this->loadAccounts($integration);

        return $back->with('status', "Loaded {$count} accounts from ".$integration->label().'.');
    }

    public function saveMapping(Request $request, string $provider): RedirectResponse
    {
        $integration = AccountingIntegration::for($provider);
        $validated = $request->validate([
            'map' => ['nullable', 'array'],
            'map.*' => ['nullable', 'string', 'max:255'],
        ]);

        $remote = collect($integration->remote_accounts ?? [])->keyBy('id');
        $map = [];

        foreach ($validated['map'] ?? [] as $code => $id) {
            $id = trim((string) $id);
            if ($id === '') {
                continue;
            }
            // Tally ledgers can be typed by name even if they were not loaded from Tally.
            if (! $remote->has($id) && $provider !== 'tally') {
                return back()->withErrors(['map' => "Account {$code}: choose an account from the list."]);
            }
            $account = $remote->get($id, ['id' => $id, 'name' => $id, 'type' => '']);
            $map[(string) $code] = ['id' => (string) $account['id'], 'name' => $account['name'], 'type' => $account['type'] ?? ''];
        }

        $integration->account_map = $map;
        $integration->save();

        return redirect()->route('accounting-integrations.edit', $provider)
            ->with('status', 'Account matching saved ('.count($map).' accounts).');
    }

    public function syncNow(AccountingSyncService $sync, string $provider): RedirectResponse
    {
        $integration = AccountingIntegration::for($provider);
        $back = redirect()->route('accounting-integrations.edit', $provider);

        if (! $integration->isConnected()) {
            return $back->withErrors(['connect' => 'Connect '.$integration->label().' first.']);
        }

        [$sent, $failed] = $sync->sync($integration, 100);
        $more = $sync->pendingJournals($integration, 1)->isNotEmpty() ? ' More are waiting: choose Sync now again.' : '';

        return $failed > 0
            ? $back->withErrors(['sync' => "{$sent} sent, {$failed} could not be sent. See the messages in the log below.{$more}"])
            : $back->with('status', "{$sent} journals sent to ".$integration->label().'.'.$more);
    }

    public function retry(string $provider): RedirectResponse
    {
        $count = AccountingSyncLog::query()->where('provider', $provider)->where('status', 'failed')
            ->update(['attempts' => 0]);

        return redirect()->route('accounting-integrations.edit', $provider)
            ->with('status', "{$count} failed journals will be tried again on the next sync.");
    }

    /** Downloads journals as a Tally import file (Gateway of Tally > Import > Vouchers). */
    public function tallyExport(Request $request, AccountingSyncService $sync): Response
    {
        $integration = AccountingIntegration::for('tally');
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $range = filled($validated['from'] ?? null) || filled($validated['to'] ?? null);

        $journals = $range
            ? AccountingJournal::query()->where('is_posted', true)->whereHas('journal_entries')
                ->when($validated['from'] ?? null, fn ($q, $from) => $q->whereDate('journal_date', '>=', $from))
                ->when($validated['to'] ?? null, fn ($q, $to) => $q->whereDate('journal_date', '<=', $to))
                ->orderBy('journal_date')->orderBy('id')->limit(5000)->get()
            : $sync->pendingJournals($integration, 5000);

        if ($journals->isEmpty()) {
            return back()->with('status', 'There are no journals to download.');
        }

        $payloads = [];
        $mapped = [];
        try {
            foreach ($journals as $journal) {
                $payload = $sync->payload($journal);
                if ($payload === null) {
                    continue;
                }
                $payloads[$journal->id] = $payload;
                $mapped[] = $sync->mapLines($integration, $payload);
            }
        } catch (AccountingSyncException $e) {
            return back()->withErrors(['sync' => $e->getMessage()]);
        }

        if (! $range) {
            $integration->provider = 'tally';
            $integration->save();
            $sync->markExported($integration, $journals->whereIn('id', array_keys($payloads)), $payloads);
        }

        $name = 'tally-journals-'.now()->format('Ymd-His').'.xml';

        return response(TallyConnector::envelope($mapped, (string) $integration->company_name), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
        ]);
    }

    protected function loadAccounts(AccountingIntegration $integration): bool
    {
        try {
            $integration->remote_accounts = $integration->connector()->fetchAccounts();
            $integration->save();

            return true;
        } catch (Throwable $e) {
            $integration->forceFill(['last_error' => $this->message($e)])->save();

            return false;
        }
    }

    protected function forgetConnection(AccountingIntegration $integration): void
    {
        $integration->access_token = null;
        $integration->refresh_token = null;
        $integration->token_expires_at = null;
        $integration->connected_at = null;
        $integration->connected_by = null;
        if ($integration->usesOAuth()) {
            $integration->company_id = null;
            $integration->company_name = null;
        }
    }

    protected function redirectUri(string $provider): string
    {
        return route('accounting-integrations.callback', $provider);
    }

    protected function message(Throwable $e): string
    {
        if ($e instanceof AccountingSyncException) {
            return $e->getMessage();
        }

        report($e);

        return 'Something went wrong talking to the accounting software: '.$e->getMessage();
    }

    /** Synced and failed journal counts per product. */
    protected function counts(): array
    {
        return AccountingSyncLog::query()
            ->selectRaw('provider, status, count(*) as total')
            ->groupBy('provider', 'status')->get()
            ->groupBy('provider')
            ->map(fn ($rows) => [
                'synced' => (int) $rows->firstWhere('status', 'synced')?->total,
                'failed' => (int) $rows->firstWhere('status', 'failed')?->total,
            ])->all();
    }
}
