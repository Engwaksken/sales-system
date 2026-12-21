@extends('layouts.app')
@section('title', 'Accounting software')
@section('content')
<div class="mx-auto max-w-5xl">
    <a href="{{ route('settings.index') }}" class="mb-2 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-800"><i class="fas fa-arrow-left" aria-hidden="true"></i> System settings</a>
    <h1 class="text-xl font-semibold text-slate-800">Accounting software</h1>
    <p class="mb-5 max-w-3xl text-sm text-slate-500">
        Connect the accounting software your accounting team uses. Every sale, payment and expense recorded here is then sent to it as a journal,
        so nobody has to type it in twice. Only the super admin can see and change these connections.
    </p>

    @if(session('status'))<div data-flash class="mb-4 rounded bg-emerald-50 p-3 text-emerald-800">{{ session('status') }}</div>@endif

    <div class="grid gap-4 sm:grid-cols-2">
        @foreach($providers as $key => $meta)
            @php
                $integration = $integrations[$key] ?? null;
                $connected = $integration?->isConnected();
                $count = $counts[$key] ?? ['synced' => 0, 'failed' => 0];
            @endphp
            <a href="{{ route('accounting-integrations.edit', $key) }}" class="group flex flex-col rounded-lg bg-white p-5 shadow transition hover:shadow-md">
                <div class="mb-3 flex items-start justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span class="flex h-11 w-11 items-center justify-center rounded-lg text-lg text-white" style="background: var(--theme-primary)"><i class="fas {{ $meta['icon'] }}" aria-hidden="true"></i></span>
                        <div>
                            <div class="font-semibold text-slate-800">{{ $meta['label'] }}</div>
                            <div class="text-xs text-slate-500">{{ $connected ? ($integration->company_name ?: 'Connected') : 'Not connected' }}</div>
                        </div>
                    </div>
                    @if($connected && $integration->is_enabled)
                        <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-800">On</span>
                    @elseif($connected)
                        <span class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-semibold text-amber-800">Paused</span>
                    @else
                        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">Off</span>
                    @endif
                </div>
                <p class="mb-4 flex-1 text-sm text-slate-500">{{ $meta['summary'] }}</p>
                <div class="flex items-center justify-between text-xs text-slate-500">
                    <span>
                        {{ number_format($count['synced']) }} sent
                        @if($count['failed'] > 0)<span class="ml-2 font-semibold text-red-600">{{ number_format($count['failed']) }} failed</span>@endif
                        @if($integration?->last_synced_at)<span class="ml-2">Last sent {{ $integration->last_synced_at->diffForHumans() }}</span>@endif
                    </span>
                    <span class="font-semibold group-hover:underline" style="color: var(--theme-primary)">Set up <i class="fas fa-arrow-right" aria-hidden="true"></i></span>
                </div>
            </a>
        @endforeach
    </div>

    <div class="mt-6 rounded-lg bg-white p-5 text-sm text-slate-600 shadow">
        <div class="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-500">How it works</div>
        <ol class="list-decimal space-y-1 pl-5">
            <li>Enter the app details from the accounting software's developer site, then choose <strong>Connect</strong> and approve access. For Tally, enter the Tally server address, or use the file download.</li>
            <li>Match this system's accounts (Cash, Sales Revenue, VAT Payable, ...) to the accounts in your books.</li>
            <li>From the start date you pick, each new sales, payment and expense journal is sent automatically. Earlier journals are left alone, so anything already entered by hand is not counted twice.</li>
            <li>If something cannot be sent (for example an account is not matched yet), it is listed with the reason and tried again every ten minutes.</li>
        </ol>
    </div>
</div>
@endsection
