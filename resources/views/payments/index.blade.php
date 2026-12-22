@extends('layouts.app')
@section('title', 'Payments')
@section('content')
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-xl font-semibold text-slate-800 flex min-w-0 items-center gap-2"><i class="fa-solid fa-money-bill-wave text-slate-400"></i> Payments</h1>
    <button type="button" onclick="openCreateModal('payments-modal', 'payments-form', '{{ route('payments.store') }}')" class="bg-indigo-600 text-white px-4 py-2 rounded-md text-sm hover:bg-indigo-700 flex items-center gap-2"><i class="fa-solid fa-plus"></i> New Payment</button>
</div>
<div class="grid grid-cols-2 md:grid-cols-2 gap-4 mb-6">
@include('partials.stat-card', ['icon' => 'fa-money-bill-wave', 'color' => 'indigo', 'label' => 'Total Payments', 'value' => $items->total()])
@include('partials.stat-card', ['icon' => 'fa-coins', 'color' => 'indigo', 'label' => 'Total Amount', 'value' => $stat1, 'href' => request()->fullUrlWithQuery(['page' => null])])
</div>
@php($isMoney = true)
@include('partials.period-stats', ['periodStats' => $periodStats, 'isMoney' => $isMoney])
<div class="filter-toolbar">
<form method="GET" class="filter-toolbar__filters">
    <div class="filter-search">
        <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-300 text-xs"></i>
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Search payments..."
               class="rounded-md border-slate-300 text-sm pl-8 pr-3 py-1.5 w-56">
    </div>
    <button type="submit" class="filter-btn" title="Search" aria-label="Search"><i class="fa-solid fa-magnifying-glass"></i></button>
    <span class="filter-toolbar__divider" aria-hidden="true"></span>
    <label class="text-slate-500"><i class="fa-solid fa-filter mr-1"></i> Period:</label>
    <select name="period" onchange="this.form.submit()" class="rounded-md border-slate-300 text-sm">
        <option value="all" {{ request('period','all')=='all'?'selected':'' }}>All Time</option>
        <option value="today" {{ request('period')=='today'?'selected':'' }}>Today</option>
        <option value="week" {{ request('period')=='week'?'selected':'' }}>This Week</option>
        <option value="month" {{ request('period')=='month'?'selected':'' }}>This Month</option>
        <option value="year" {{ request('period')=='year'?'selected':'' }}>This Year</option>
    </select>
    <select name="branch_id" aria-label="Branch" class="rounded-md border-slate-300 text-sm" onchange="this.form.submit()">
        <option value="">All branches</option>
        @foreach($branch_options as $branch)<option value="{{ $branch->id }}" @selected((string)request('branch_id') === (string)$branch->id)>{{ $branch->name }}</option>@endforeach
    </select>
    <select name="payment_method" aria-label="Payment method" class="rounded-md border-slate-300 text-sm" onchange="this.form.submit()">
        <option value="">All methods</option>
        @foreach($payment_methods as $method)<option value="{{ $method }}" @selected(request('payment_method') === $method)>{{ $method }}</option>@endforeach
    </select>
    <select name="product_id" aria-label="Product" class="rounded-md border-slate-300 text-sm" onchange="this.form.submit()">
        <option value="">All products</option>
        @foreach($product_options as $product)<option value="{{ $product->id }}" @selected((string)request('product_id') === (string)$product->id)>{{ $product->name }}</option>@endforeach
    </select>
    @if(request('q') || (request('period') && request('period') !== 'all') || request('branch_id') || request('payment_method') || request('product_id'))
    <a href="{{ route('payments.index') }}" class="filter-clear"><i class="fa-solid fa-xmark"></i> Clear</a>
    @endif
</form>
<div class="filter-toolbar__actions">
<details class="export-menu">
  <summary class="cursor-pointer px-4 py-2 text-sm text-slate-600 flex items-center gap-2 list-none">
    <i class="fa-solid fa-file-export"></i> Export <i class="fa-solid fa-chevron-down text-xs ml-1"></i>
  </summary>
  <form method="GET" action="{{ route('payments.export.csv') }}" class="px-4 pb-4 pt-2 border-t border-slate-100">
    <div class="text-xs text-slate-400 mb-2">Select the columns to include:</div>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-2 mb-3 text-sm">
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="transaction_type" checked class="rounded border-slate-300"> Transaction Type</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="invoice_no" checked class="rounded border-slate-300"> Invoice No</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="receipt_no" checked class="rounded border-slate-300"> Receipt No</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="customer_id" checked class="rounded border-slate-300"> Customer</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="supplier_id" checked class="rounded border-slate-300"> Supplier</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="sale_id" checked class="rounded border-slate-300"> Sale</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="amount" checked class="rounded border-slate-300"> Amount</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="method" checked class="rounded border-slate-300"> Method</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="status" checked class="rounded border-slate-300"> Status</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="received_by" checked class="rounded border-slate-300"> Receivedby</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="created_by" checked class="rounded border-slate-300"> Createdby</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="updated_by" checked class="rounded border-slate-300"> Updatedby</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="created_at" checked class="rounded border-slate-300"> Created At</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="updated_at" checked class="rounded border-slate-300"> Updated At</label>
    </div>
     <input type="hidden" name="period" value="{{ request('period', 'all') }}">
     <input type="hidden" name="q" value="{{ request('q', '') }}">
     <input type="hidden" name="branch_id" value="{{ request('branch_id', '') }}">
     <input type="hidden" name="payment_method" value="{{ request('payment_method', '') }}">
     <input type="hidden" name="product_id" value="{{ request('product_id', '') }}">
    <div class="flex items-center gap-2">
      <button formaction="{{ route('payments.export.csv') }}" class="bg-indigo-600 text-white px-4 py-1.5 rounded-md text-sm flex items-center gap-2"><i class="fa-solid fa-file-csv"></i> Export CSV</button>
      <button formaction="{{ route('payments.export.pdf') }}" class="bg-slate-600 text-white px-4 py-1.5 rounded-md text-sm flex items-center gap-2"><i class="fa-solid fa-file-pdf"></i> Export PDF</button>
    </div>
  </form>
</details>
</div>
</div>
@if(session('status'))
<div data-flash class="mb-4 rounded-md bg-emerald-50 text-emerald-700 px-4 py-2 text-sm">{{ session('status') }}</div>
@endif
@if($errors->any())
<div data-flash class="mb-4 rounded-md bg-red-50 text-red-700 px-4 py-2 text-sm">
<ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
</div>
@endif
<div class="bg-white shadow rounded-lg overflow-x-auto">
<table class="min-w-full divide-y divide-slate-200">
<thead class="bg-slate-50"><tr><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Invoice No</th><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Receipt No</th><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Amount</th><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Method</th><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Status</th><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Createdby</th><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Updatedby</th><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Created At</th><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Updated At</th><th class="px-4 py-2"></th></tr></thead>
<tbody class="divide-y divide-slate-100">
@forelse($items as $row)
<tr><td class='px-4 py-2 text-sm text-slate-700'>{{ $row->invoice_no }}</td><td class='px-4 py-2 text-sm text-slate-700'>{{ $row->receipt_no }}</td><td class='px-4 py-2 text-sm text-slate-700'>{{ $row->amount }}</td><td class='px-4 py-2 text-sm text-slate-700'>{{ $row->method }}</td><td class='px-4 py-2 text-sm text-slate-700'>{{ $row->status }}</td><td class='px-4 py-2 text-sm text-slate-700'>{{ $row->createdBy?->name ?? '-' }}</td><td class='px-4 py-2 text-sm text-slate-700'>{{ $row->updatedBy?->name ?? '-' }}</td><td class='px-4 py-2 text-sm text-slate-500'>{{ $row->created_at?->format('d M Y H:i') ?? '-' }}</td><td class='px-4 py-2 text-sm text-slate-500'>{{ $row->updated_at?->format('d M Y H:i') ?? '-' }}</td><td class="px-4 py-2 text-right text-sm space-x-3 whitespace-nowrap">
<a href="{{ route('payments.receipt-preview', $row->id) }}" title="Preview Receipt Before Download" class="text-emerald-600 hover:text-emerald-800"><i class="fa-solid fa-receipt"></i></a>
<button type="button" title="View Payment Details" onclick='openViewModal("payments-modal", "payments-form", @json($row))' class="text-slate-500 hover:text-slate-700"><i class="fa-solid fa-eye"></i></button>
<button type="button" title="Edit" onclick='openEditModal("payments-modal", "payments-form", "{{ route('payments.update', $row->id) }}", @json($row))' class="text-indigo-600 hover:text-indigo-800"><i class="fa-solid fa-pen"></i></button>
<form method="POST" action="{{ route('payments.destroy', $row->id) }}" class="inline" data-confirm="Delete this record?">
@csrf @method('DELETE')
<button title="Delete" class="text-red-600 hover:text-red-800"><i class="fa-solid fa-trash"></i></button>
</form>
</td></tr>
@empty
<tr><td colspan="10" class="px-4 py-6 text-center text-sm text-slate-400">No records yet.</td></tr>
@endforelse
</tbody>
</table>
</div>
<div class="mt-4">{{ $items->links() }}</div>

<div id="payments-modal" class="fixed inset-0 bg-black/40 hidden items-center justify-center z-30 p-4">
  <div class="bg-white rounded-xl max-w-2xl w-full max-h-[90vh] overflow-y-auto p-6">
    <div class="flex justify-between items-center mb-4">
      <h2 id="payments-modal-title" class="font-semibold text-lg flex items-center gap-2"><i class="fa-solid fa-money-bill-wave text-indigo-500"></i> New Payment</h2>
      <button type="button" onclick="closeModal('payments-modal')" class="text-slate-400 text-xl leading-none">&times;</button>
    </div>
    <form id="payments-form" method="POST" action="{{ route('payments.store') }}" class="space-y-4">
      @csrf
      <input type="hidden" name="_method" value="POST">
      <div>
  <label class="block text-sm font-medium text-slate-700 mb-1">Transaction Type</label>
  <select name="transaction_type" class="w-full rounded-md border-slate-300 shadow-sm" required><option value='sale'>sale</option><option value='purchase'>purchase</option></select>
</div>
<div>
  <label class="block text-sm font-medium text-slate-700 mb-1">Invoice No</label>
  <input type="text" name="invoice_no" class="w-full rounded-md border-slate-300 shadow-sm" required>
</div>
<div>
  <label class="block text-sm font-medium text-slate-700 mb-1">Receipt No</label>
  <input type="text" name="receipt_no" class="w-full rounded-md border-slate-300 shadow-sm" required>
</div>
<div>
  <label class="block text-sm font-medium text-slate-700 mb-1">Customer Name</label>
  <select name="customer_id" class="w-full rounded-md border-slate-300 shadow-sm" >
    <option value="">-- Select Customer Name --</option>
    @foreach($customer_options as $opt)
    <option value="{{ $opt->id }}">{{ $opt->name }}</option>
    @endforeach
  </select>
</div>
<div>
  <label class="block text-sm font-medium text-slate-700 mb-1">Supplier Name</label>
  <select name="supplier_id" class="w-full rounded-md border-slate-300 shadow-sm" >
    <option value="">-- Select Supplier Name --</option>
    @foreach($supplier_options as $opt)
    <option value="{{ $opt->id }}">{{ $opt->name }}</option>
    @endforeach
  </select>
</div>
<div>
  <label class="block text-sm font-medium text-slate-700 mb-1">Invoice / Sale</label>
  <select name="sale_id" class="w-full rounded-md border-slate-300 shadow-sm" >
    <option value="">-- Select Invoice / Sale --</option>
    @foreach($sale_options as $opt)
    <option value="{{ $opt->id }}">{{ $opt->invoice_no ?: ('Sale #'.$opt->id) }}</option>
    @endforeach
  </select>
</div>
<div>
  <label class="block text-sm font-medium text-slate-700 mb-1">Amount</label>
  <input type="number" step='0.01' name="amount" class="w-full rounded-md border-slate-300 shadow-sm" required>
</div>
<div>
  <label class="block text-sm font-medium text-slate-700 mb-1">Method</label>
  <input type="text" name="method" class="w-full rounded-md border-slate-300 shadow-sm" required>
</div>
<div>
  <label class="block text-sm font-medium text-slate-700 mb-1">Status</label>
  <select name="status" class="w-full rounded-md border-slate-300 shadow-sm" required><option value='successful'>successful</option><option value='failed'>failed</option></select>
</div>
<div>
  <label class="block text-sm font-medium text-slate-700 mb-1">Received By Name</label>
  <select name="received_by" class="w-full rounded-md border-slate-300 shadow-sm" required>
    <option value="">-- Select Received By Name --</option>
    @foreach($received_by_options as $opt)
    <option value="{{ $opt->id }}">{{ $opt->name }}</option>
    @endforeach
  </select>
</div>
      <div class="pt-2 flex items-center gap-2">
        <button type="submit" class="bg-indigo-600 text-white px-4 py-2 rounded-md text-sm hover:bg-indigo-700 flex items-center gap-2"><i class="fa-solid fa-check"></i> Save</button>
        <button type="button" onclick="closeModal('payments-modal')" class="text-sm text-slate-500">Cancel</button>
      </div>
    </form>
  </div>
</div>
@endsection
