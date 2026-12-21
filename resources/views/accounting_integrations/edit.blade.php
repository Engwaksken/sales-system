@extends('layouts.app')
@section('title', $meta['label'].' | Accounting software')
@section('content')
@php
    $connected = $integration->isConnected();
    $isTally = $provider === 'tally';
    $input = 'block w-full rounded-lg border-slate-300 text-sm';
    $primaryButton = 'inline-flex items-center gap-2 rounded px-4 py-2 text-sm font-semibold text-white disabled:opacity-60';
    $softButton = 'inline-flex items-center gap-2 rounded border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50';
    $card = 'mb-5 rounded-lg bg-white p-5 shadow';
    $step = 'mb-1 text-xs font-semibold uppercase tracking-wider text-slate-500';
@endphp
<div class="mx-auto max-w-5xl">
    <a href="{{ route('accounting-integrations.index') }}" class="mb-2 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-800"><i class="fas fa-arrow-left" aria-hidden="true"></i> Accounting software</a>
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <span class="flex h-11 w-11 items-center justify-center rounded-lg text-lg text-white" style="background: var(--theme-primary)"><i class="fas {{ $meta['icon'] }}" aria-hidden="true"></i></span>
            <div>
                <h1 class="text-xl font-semibold text-slate-800">{{ $meta['label'] }}</h1>
                <p class="text-sm text-slate-500">
                    @if($connected)
                        Connected to <strong>{{ $integration->company_name ?: $integration->host }}</strong>
                        @if($integration->connected_at) on {{ $integration->connected_at->format('d M Y') }}@endif
                        @if($integration->connectedBy) by {{ $integration->connectedBy->name }}@endif
                    @else
                        Not connected yet
                    @endif
                </p>
            </div>
        </div>
        @if($connected && $integration->is_enabled)
            <span class="rounded-full bg-emerald-100 px-3 py-1 text-sm font-semibold text-emerald-800">Sending journals</span>
        @elseif($connected)
            <span class="rounded-full bg-amber-100 px-3 py-1 text-sm font-semibold text-amber-800">Paused</span>
        @endif
    </div>

    @if(session('status'))<div data-flash class="mb-4 rounded bg-emerald-50 p-3 text-emerald-800">{{ session('status') }}</div>@endif
    @if($errors->any())
        <div data-flash class="mb-4 rounded bg-red-50 p-3 text-red-700">
            @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif
    @if($integration->last_error && ! $errors->any())
        <div class="mb-4 rounded border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
            <i class="fas fa-triangle-exclamation mr-1" aria-hidden="true"></i> Last problem: {{ $integration->last_error }}
        </div>
    @endif

    {{-- 1. CONNECTION DETAILS --}}
    <form method="POST" action="{{ route('accounting-integrations.update', $provider) }}" class="{{ $card }}">
        @csrf
        @method('PUT')
        <div class="{{ $step }}">Step 1</div>
        <h2 class="mb-1 text-lg font-semibold text-slate-800">Connection details</h2>

        @if($isTally)
            <p class="mb-4 text-sm text-slate-500">
                In Tally, turn on <em>Connectivity &gt; Client/Server configuration &gt; TallyPrime acts as: Server</em> (or Both) and note the port, usually 9000.
                This website must be able to reach that computer, for example through a fixed public address or VPN.
                If it cannot, leave the address blank and use <strong>Download for Tally</strong> in step 3 instead.
            </p>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="text-sm">
                    <span class="mb-1 block text-slate-600">Tally server address</span>
                    <input type="url" name="host" value="{{ old('host', $integration->host) }}" placeholder="http://203.0.113.10:9000" class="{{ $input }}">
                </label>
                <label class="text-sm">
                    <span class="mb-1 block text-slate-600">Company name in Tally</span>
                    <input type="text" name="company_name" value="{{ old('company_name', $integration->company_name) }}" maxlength="255" placeholder="Exactly as shown in Tally" class="{{ $input }}">
                    <small class="text-xs text-slate-400">Leave blank to use the company open in Tally.</small>
                </label>
            </div>
        @else
            <p class="mb-4 text-sm text-slate-500">
                Create an app on the <a href="{{ $meta['portal'] }}" target="_blank" rel="noopener" class="font-semibold underline">{{ $meta['portal_label'] }}</a>,
                @if($provider === 'zoho') choosing <em>Server-based Applications</em>, @endif
                add the redirect address below to it, then copy its client ID and client secret here.
            </p>
            <div class="mb-4">
                <span class="mb-1 block text-sm text-slate-600">Redirect address (paste this into the app)</span>
                <div class="flex gap-2">
                    <input type="text" readonly value="{{ $redirectUri }}" id="redirect-uri" class="{{ $input }} bg-slate-50 font-mono text-xs">
                    <button type="button" class="{{ $softButton }}" onclick="navigator.clipboard.writeText(document.getElementById('redirect-uri').value); this.querySelector('span').textContent = 'Copied';"><i class="fas fa-copy" aria-hidden="true"></i><span>Copy</span></button>
                </div>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="text-sm">
                    <span class="mb-1 block text-slate-600">Client ID</span>
                    <input type="text" name="client_id" value="{{ old('client_id', $integration->client_id) }}" maxlength="255" autocomplete="off" class="{{ $input }} font-mono">
                </label>
                <label class="text-sm">
                    <span class="mb-1 block text-slate-600">Client secret</span>
                    <input type="password" name="client_secret" value="" maxlength="500" autocomplete="new-password" placeholder="{{ filled($integration->client_secret) ? 'Saved. Leave blank to keep it.' : '' }}" class="{{ $input }} font-mono">
                </label>
                @if($provider === 'quickbooks')
                    <label class="text-sm">
                        <span class="mb-1 block text-slate-600">QuickBooks environment</span>
                        <select name="environment" class="{{ $input }}">
                            <option value="production" @selected(old('environment', $integration->environment) === 'production')>Production (your real books)</option>
                            <option value="sandbox" @selected(old('environment', $integration->environment) === 'sandbox')>Sandbox (testing)</option>
                        </select>
                    </label>
                @endif
                @if($provider === 'zoho')
                    <label class="text-sm">
                        <span class="mb-1 block text-slate-600">Zoho data centre</span>
                        <select name="region" class="{{ $input }}">
                            @foreach(\App\Models\AccountingIntegration::ZOHO_REGIONS as $value => $label)
                                <option value="{{ $value }}" @selected(old('region', $integration->region ?: 'com') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <small class="text-xs text-slate-400">The address you sign in to Zoho Books at.</small>
                    </label>
                @endif
                @if(in_array($provider, ['zoho', 'sage'], true) && $connected)
                    <label class="text-sm">
                        <span class="mb-1 block text-slate-600">{{ $provider === 'zoho' ? 'Organization ID' : 'Business ID' }}</span>
                        <input type="text" name="company_id" value="{{ old('company_id', $integration->company_id) }}" maxlength="255" class="{{ $input }} font-mono">
                        <small class="text-xs text-slate-400">Change only if you use more than one {{ $provider === 'zoho' ? 'organization' : 'business' }}.</small>
                    </label>
                @endif
            </div>
            <p class="mt-3 text-xs text-slate-400">Changing the client ID, environment or data centre signs you out, and you will need to connect again. Secrets and sign-in tokens are stored encrypted.</p>
        @endif

        <div class="mt-5 grid gap-4 border-t pt-4 sm:grid-cols-3">
            <label class="flex items-start gap-3 text-sm">
                <input type="checkbox" name="is_enabled" value="1" class="mt-1 rounded border-slate-300" @checked(old('is_enabled', $integration->is_enabled))>
                <span><strong class="block text-slate-700">Send journals</strong><span class="text-slate-500">Turn off to pause without disconnecting.</span></span>
            </label>
            <label class="flex items-start gap-3 text-sm">
                <input type="checkbox" name="auto_sync" value="1" class="mt-1 rounded border-slate-300" @checked(old('auto_sync', $integration->exists ? $integration->auto_sync : true))>
                <span><strong class="block text-slate-700">Send straight away</strong><span class="text-slate-500">As each sale, payment or expense is saved. Otherwise every ten minutes or with Sync now.</span></span>
            </label>
            <label class="text-sm">
                <span class="mb-1 block font-semibold text-slate-700">Send journals dated from</span>
                <input type="date" name="sync_from" value="{{ old('sync_from', $integration->sync_from?->format('Y-m-d')) }}" class="{{ $input }}">
                <small class="text-xs text-slate-400">Earlier journals are not sent, so work already entered by hand is not counted twice.</small>
            </label>
        </div>

        <div class="mt-5 flex justify-end">
            <button type="submit" class="{{ $primaryButton }}" style="background: var(--theme-primary)"><i class="fas fa-floppy-disk" aria-hidden="true"></i> Save</button>
        </div>
    </form>

    {{-- CONNECT / TEST --}}
    @if($integration->exists)
        <div class="{{ $card }} flex flex-wrap items-center justify-between gap-3">
            <div class="text-sm text-slate-600">
                @if($connected)
                    <i class="fas fa-circle-check text-emerald-600" aria-hidden="true"></i>
                    {{ $isTally ? 'Tally address saved.' : 'Signed in to '.$meta['label'].'.' }} Check the connection or load the chart of accounts again at any time.
                @elseif($isTally)
                    No Tally address saved: use the file download in step 3, or enter an address above.
                @else
                    Save the client ID and secret, then connect and approve access in {{ $meta['label'] }}.
                @endif
            </div>
            <div class="flex flex-wrap gap-2">
                @if($integration->usesOAuth())
                    <form method="POST" action="{{ route('accounting-integrations.connect', $provider) }}">
                        @csrf
                        <button class="{{ $primaryButton }}" style="background: var(--theme-primary)"><i class="fas fa-plug" aria-hidden="true"></i> {{ $connected ? 'Reconnect' : 'Connect' }}</button>
                    </form>
                @endif
                @if($connected)
                    <form method="POST" action="{{ route('accounting-integrations.test', $provider) }}">
                        @csrf
                        <button class="{{ $softButton }}"><i class="fas fa-stethoscope" aria-hidden="true"></i> Test connection</button>
                    </form>
                    <form method="POST" action="{{ route('accounting-integrations.accounts', $provider) }}">
                        @csrf
                        <button class="{{ $softButton }}"><i class="fas fa-rotate" aria-hidden="true"></i> Load accounts</button>
                    </form>
                    <form method="POST" action="{{ route('accounting-integrations.disconnect', $provider) }}" onsubmit="return confirm('Disconnect {{ $meta['label'] }}? Nothing more will be sent until you connect again.')">
                        @csrf
                        <button class="{{ $softButton }} text-red-600"><i class="fas fa-link-slash" aria-hidden="true"></i> Disconnect</button>
                    </form>
                @endif
            </div>
        </div>
    @endif

    {{-- 2. ACCOUNT MATCHING --}}
    @if($integration->exists)
        <form method="POST" action="{{ route('accounting-integrations.mapping', $provider) }}" class="{{ $card }}">
            @csrf
            @method('PUT')
            <div class="{{ $step }}">Step 2</div>
            <h2 class="mb-1 text-lg font-semibold text-slate-800">Match your accounts</h2>
            <p class="mb-4 text-sm text-slate-500">
                For each account in this system, choose the account in {{ $meta['label'] }} it should post to. Accounts marked <span class="rounded bg-sky-100 px-1.5 text-xs font-semibold text-sky-800">in use</span> already have journals and must be matched.
                @if($provider === 'sage')
                    Sage does not accept journals on control accounts (Debtors, Creditors, VAT), so match those to a clearing account and settle it in Sage.
                @elseif($provider === 'quickbooks' || $provider === 'zoho')
                    Lines on an Accounts Receivable account are booked against the sale's customer, who is added to {{ $meta['label'] }} if needed.
                @else
                    Type the exact ledger name as it appears in Tally{{ $remoteAccounts->isNotEmpty() ? ', or pick one loaded from Tally' : '' }}.
                @endif
            </p>
            @if(! $isTally && $remoteAccounts->isEmpty())
                <p class="rounded bg-slate-50 p-3 text-sm text-slate-500">Connect first: the {{ $meta['label'] }} accounts are loaded when you connect.</p>
            @else
                @if($isTally)
                    <datalist id="tally-ledgers">
                        @foreach($remoteAccounts as $account)<option value="{{ $account['id'] }}">{{ $account['type'] }}</option>@endforeach
                    </datalist>
                @endif
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="border-b text-left text-xs uppercase tracking-wider text-slate-500">
                                <th class="py-2 pr-3">Account here</th>
                                <th class="py-2 pr-3">Type</th>
                                <th class="py-2">Account in {{ $meta['label'] }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($accounts as $account)
                                @php $current = $integration->mappedAccount($account->account_code)['id'] ?? ''; @endphp
                                <tr class="border-b last:border-0">
                                    <td class="py-2 pr-3">
                                        <span class="font-mono text-slate-500">{{ $account->account_code }}</span>
                                        <span class="text-slate-800">{{ $account->account_name }}</span>
                                        @isset($usedCodes[$account->account_code])<span class="ml-1 rounded bg-sky-100 px-1.5 text-xs font-semibold text-sky-800">in use</span>@endisset
                                    </td>
                                    <td class="py-2 pr-3 text-slate-500">{{ $account->account_type }}</td>
                                    <td class="py-2">
                                        @if($isTally)
                                            <input type="text" name="map[{{ $account->account_code }}]" value="{{ old('map.'.$account->account_code, $current) }}" list="tally-ledgers" maxlength="255" placeholder="Tally ledger name" class="{{ $input }}">
                                        @else
                                            <select name="map[{{ $account->account_code }}]" class="{{ $input }} {{ ($current === '' && isset($usedCodes[$account->account_code])) ? 'border-amber-400' : '' }}">
                                                <option value="">Not matched</option>
                                                @foreach($remoteAccounts as $remote)
                                                    <option value="{{ $remote['id'] }}" @selected((string) old('map.'.$account->account_code, $current) === (string) $remote['id'])>
                                                        {{ $remote['code'] ? $remote['code'].' ' : '' }}{{ $remote['name'] }}{{ $remote['type'] ? ' ('.$remote['type'].')' : '' }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mt-4 flex justify-end">
                    <button type="submit" class="{{ $primaryButton }}" style="background: var(--theme-primary)"><i class="fas fa-floppy-disk" aria-hidden="true"></i> Save matching</button>
                </div>
            @endif
        </form>
    @endif

    {{-- 3. SYNC --}}
    @if($integration->exists)
        <div class="{{ $card }}">
            <div class="{{ $step }}">Step 3</div>
            <h2 class="mb-3 text-lg font-semibold text-slate-800">Sending journals</h2>
            <div class="mb-4 grid gap-3 sm:grid-cols-3">
                <div class="rounded-lg bg-slate-50 p-3"><div class="text-xs text-slate-500">Sent</div><div class="text-xl font-semibold text-slate-800">{{ number_format($counts['synced']) }}</div></div>
                <div class="rounded-lg bg-slate-50 p-3"><div class="text-xs text-slate-500">Waiting</div><div class="text-xl font-semibold text-slate-800">{{ number_format($waiting) }}</div></div>
                <div class="rounded-lg bg-slate-50 p-3"><div class="text-xs text-slate-500">Could not send</div><div class="text-xl font-semibold {{ $counts['failed'] ? 'text-red-600' : 'text-slate-800' }}">{{ number_format($counts['failed']) }}</div></div>
            </div>
            <div class="flex flex-wrap gap-2">
                @if($connected)
                    <form method="POST" action="{{ route('accounting-integrations.sync', $provider) }}">
                        @csrf
                        <button class="{{ $primaryButton }}" style="background: var(--theme-primary)"><i class="fas fa-paper-plane" aria-hidden="true"></i> Sync now</button>
                    </form>
                @endif
                @if($counts['failed'] > 0)
                    <form method="POST" action="{{ route('accounting-integrations.retry', $provider) }}">
                        @csrf
                        <button class="{{ $softButton }}"><i class="fas fa-rotate-right" aria-hidden="true"></i> Try failed ones again</button>
                    </form>
                @endif
            </div>

            @if($isTally)
                <div class="mt-5 border-t pt-4">
                    <h3 class="mb-1 font-semibold text-slate-700">Download for Tally</h3>
                    <p class="mb-3 text-sm text-slate-500">Import the file in Tally from <em>Gateway of Tally &gt; Import &gt; Vouchers</em>. The new-journals download includes everything not yet sent and marks it as sent; a date range download can be repeated and marks nothing.</p>
                    <div class="flex flex-wrap items-end gap-3">
                        <a href="{{ route('accounting-integrations.tally-export') }}" class="{{ $primaryButton }}" style="background: var(--theme-primary)"><i class="fas fa-file-arrow-down" aria-hidden="true"></i> Download new journals</a>
                        <form method="GET" action="{{ route('accounting-integrations.tally-export') }}" class="flex flex-wrap items-end gap-2">
                            <label class="text-sm"><span class="mb-1 block text-slate-600">From</span><input type="date" name="from" required class="{{ $input }}"></label>
                            <label class="text-sm"><span class="mb-1 block text-slate-600">To</span><input type="date" name="to" required class="{{ $input }}"></label>
                            <button class="{{ $softButton }}"><i class="fas fa-calendar" aria-hidden="true"></i> Download range</button>
                        </form>
                    </div>
                </div>
            @endif

            <div class="mt-5 overflow-x-auto border-t pt-4">
                <h3 class="mb-2 font-semibold text-slate-700">Recent activity</h3>
                @if($logs->isEmpty())
                    <p class="text-sm text-slate-500">Nothing sent yet.</p>
                @else
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="border-b text-left text-xs uppercase tracking-wider text-slate-500">
                                <th class="py-2 pr-3">When</th>
                                <th class="py-2 pr-3">Journal</th>
                                <th class="py-2 pr-3">Status</th>
                                <th class="py-2">Details</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($logs as $log)
                                <tr class="border-b align-top last:border-0">
                                    <td class="whitespace-nowrap py-2 pr-3 text-slate-500">{{ $log->updated_at?->format('d M Y H:i') }}</td>
                                    <td class="py-2 pr-3">
                                        @if($log->journal)
                                            <a href="{{ route('accounting_journals.show', $log->journal_id) }}" class="font-mono text-slate-700 hover:underline">{{ $log->journal->journal_no }}</a>
                                            <div class="text-xs text-slate-500">{{ \Illuminate\Support\Str::limit($log->journal->description, 60) }}</div>
                                        @else
                                            <span class="font-mono text-slate-500">{{ $log->payload['number'] ?? '#'.$log->journal_id }}</span>
                                        @endif
                                        @if($log->action === 'reverse')<div class="text-xs font-semibold text-slate-600">Reversal</div>@endif
                                    </td>
                                    <td class="py-2 pr-3">
                                        @php
                                            $badge = ['synced' => 'bg-emerald-100 text-emerald-800', 'failed' => 'bg-red-100 text-red-700', 'pending' => 'bg-slate-100 text-slate-700', 'cancelled' => 'bg-slate-100 text-slate-500'][$log->status] ?? 'bg-slate-100 text-slate-700';
                                            $word = ['synced' => 'Sent', 'failed' => 'Not sent', 'pending' => 'Waiting', 'cancelled' => 'Cancelled'][$log->status] ?? $log->status;
                                        @endphp
                                        <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $badge }}">{{ $word }}</span>
                                    </td>
                                    <td class="py-2 text-slate-600">
                                        @if($log->status === 'synced')
                                            {{ $log->external_id === 'file' ? 'In a downloaded Tally file' : 'ID in '.$meta['label'].': '.$log->external_id }}
                                        @else
                                            {{ $log->message }}
                                            @if($log->status === 'failed')<div class="text-xs text-slate-400">{{ $log->attempts }} {{ \Illuminate\Support\Str::plural('try', $log->attempts) }}{{ $log->attempts >= \App\Models\AccountingSyncLog::MAX_ATTEMPTS ? ', stopped retrying' : '' }}</div>@endif
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>
    @endif
</div>
@endsection
