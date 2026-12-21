<?php

namespace App\Models;

use App\Models\Concerns\HasUserstamps;
use App\Services\AccountingSync\Connectors\Connector;
use App\Services\AccountingSync\Connectors\QuickBooksConnector;
use App\Services\AccountingSync\Connectors\SageConnector;
use App\Services\AccountingSync\Connectors\TallyConnector;
use App\Services\AccountingSync\Connectors\ZohoBooksConnector;
use Illuminate\Database\Eloquent\Model;

/**
 * A connection to an outside accounting product. Secrets and tokens are
 * encrypted at rest with APP_KEY and never shown back in a form.
 */
class AccountingIntegration extends Model
{
    use HasUserstamps;

    public const PROVIDERS = [
        'quickbooks' => [
            'label' => 'QuickBooks Online',
            'icon' => 'fa-book',
            'auth' => 'oauth',
            'summary' => 'Intuit QuickBooks Online, connected with your Intuit developer app.',
            'portal' => 'https://developer.intuit.com/app/developer/dashboard',
            'portal_label' => 'Intuit Developer dashboard',
            'connector' => QuickBooksConnector::class,
        ],
        'zoho' => [
            'label' => 'Zoho Books',
            'icon' => 'fa-book-open',
            'auth' => 'oauth',
            'summary' => 'Zoho Books, connected with a server-based client from the Zoho API Console.',
            'portal' => 'https://api-console.zoho.com/',
            'portal_label' => 'Zoho API Console',
            'connector' => ZohoBooksConnector::class,
        ],
        'sage' => [
            'label' => 'Sage Accounting',
            'icon' => 'fa-calculator',
            'auth' => 'oauth',
            'summary' => 'Sage Accounting (Sage Business Cloud), connected with your Sage developer app.',
            'portal' => 'https://developerselfservice.sageone.com/',
            'portal_label' => 'Sage Developer Self Service',
            'connector' => SageConnector::class,
        ],
        'tally' => [
            'label' => 'Tally',
            'icon' => 'fa-table-list',
            'auth' => 'tally',
            'summary' => 'TallyPrime or Tally.ERP 9, sent straight to Tally or downloaded as a file to import.',
            'portal' => null,
            'portal_label' => null,
            'connector' => TallyConnector::class,
        ],
    ];

    /** Zoho data centres: the domain suffix used for accounts.zoho.* and www.zohoapis.*. */
    public const ZOHO_REGIONS = [
        'com' => 'United States (zoho.com)',
        'eu' => 'Europe (zoho.eu)',
        'in' => 'India (zoho.in)',
        'com.au' => 'Australia (zoho.com.au)',
        'jp' => 'Japan (zoho.jp)',
        'ca' => 'Canada (zohocloud.ca)',
        'sa' => 'Saudi Arabia (zoho.sa)',
    ];

    protected $table = 'accounting_integrations';

    protected $fillable = [
        'provider',
        'is_enabled',
        'auto_sync',
        'environment',
        'client_id',
        'client_secret',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'company_id',
        'company_name',
        'region',
        'host',
        'account_map',
        'remote_accounts',
        'sync_from',
        'connected_at',
        'connected_by',
        'last_synced_at',
        'last_error',
        'created_by',
        'updated_by',
    ];

    protected $hidden = [
        'client_secret',
        'access_token',
        'refresh_token',
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
        'auto_sync' => 'boolean',
        'client_secret' => 'encrypted',
        'access_token' => 'encrypted',
        'refresh_token' => 'encrypted',
        'token_expires_at' => 'datetime',
        'account_map' => 'array',
        'remote_accounts' => 'array',
        'sync_from' => 'date',
        'connected_at' => 'datetime',
        'last_synced_at' => 'datetime',
    ];

    public static function for(string $provider): self
    {
        abort_unless(isset(self::PROVIDERS[$provider]), 404);

        return self::query()->firstOrNew(['provider' => $provider], [
            'environment' => 'production',
            'region' => $provider === 'zoho' ? 'com' : null,
            'host' => $provider === 'tally' ? 'http://localhost:9000' : null,
            'auto_sync' => true,
        ]);
    }

    /** Enabled connections that push new journals as they happen. */
    public static function autoSyncing()
    {
        return self::query()->where('is_enabled', true)->where('auto_sync', true)->get()
            ->filter(fn (self $integration) => $integration->isConnected());
    }

    public function meta(string $key): mixed
    {
        return self::PROVIDERS[$this->provider][$key] ?? null;
    }

    public function label(): string
    {
        return (string) $this->meta('label');
    }

    public function usesOAuth(): bool
    {
        return $this->meta('auth') === 'oauth';
    }

    /** Ready to send journals: signed in (OAuth) or given a Tally address and company. */
    public function isConnected(): bool
    {
        if ($this->provider === 'tally') {
            return filled($this->host) && filled($this->company_name);
        }

        return filled($this->refresh_token) && filled($this->company_id);
    }

    public function connector(): Connector
    {
        $class = $this->meta('connector');

        return new $class($this);
    }

    /** The outside account a local chart-of-accounts code is mapped to, or null. */
    public function mappedAccount(string $code): ?array
    {
        $mapped = ($this->account_map ?? [])[$code] ?? null;

        return is_array($mapped) && filled($mapped['id'] ?? null) ? $mapped : null;
    }

    public function connectedBy()
    {
        return $this->belongsTo(User::class, 'connected_by');
    }

    public function syncLogs()
    {
        return $this->hasMany(AccountingSyncLog::class, 'provider', 'provider');
    }
}
