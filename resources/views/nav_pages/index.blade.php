@extends('layouts.app')
@section('title', 'Nav Pages')
@section('content')
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-xl font-semibold text-slate-800 flex min-w-0 items-center gap-2"><i class="fa-solid fa-bars text-slate-400"></i> Nav Pages</h1>
    <button type="button" onclick="openCreateModal('nav_pages-modal', 'nav_pages-form', '{{ route('nav_pages.store') }}')" class="bg-indigo-600 text-white px-4 py-2 rounded-md text-sm hover:bg-indigo-700 flex items-center gap-2"><i class="fa-solid fa-plus"></i> New Nav Page</button>
</div>
<div class="grid grid-cols-2 md:grid-cols-2 gap-4 mb-6">
@include('partials.stat-card', ['icon' => 'fa-bars', 'color' => 'indigo', 'label' => 'Total Nav Pages', 'value' => $items->total()])
@include('partials.stat-card', ['icon' => 'fa-circle-check', 'color' => 'emerald', 'label' => 'Active', 'value' => $stat1, 'href' => request()->fullUrlWithQuery(['active' => request()->boolean('active') ? null : 1, 'page' => null]), 'active' => request()->boolean('active')])
</div>
@php($isMoney = false)
@include('partials.period-stats', ['periodStats' => $periodStats, 'isMoney' => $isMoney])
<div class="filter-toolbar">
<form method="GET" class="filter-toolbar__filters">
    @include('partials.card-filter-inputs', ['keys' => ['active']])
    <div class="filter-search">
        <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-300 text-xs"></i>
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Search nav pages..."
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
    @if(request('q') || request('active') || (request('period') && request('period') !== 'all'))
    <a href="{{ route('nav_pages.index') }}" class="filter-clear"><i class="fa-solid fa-xmark"></i> Clear</a>
    @endif
</form>
<div class="filter-toolbar__actions">
<details class="export-menu">
  <summary class="cursor-pointer px-4 py-2 text-sm text-slate-600 flex items-center gap-2 list-none">
    <i class="fa-solid fa-file-export"></i> Export <i class="fa-solid fa-chevron-down text-xs ml-1"></i>
  </summary>
  <form method="GET" action="{{ route('nav_pages.export.csv') }}" class="px-4 pb-4 pt-2 border-t border-slate-100">
    <div class="text-xs text-slate-400 mb-2">Select the columns to include:</div>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-2 mb-3 text-sm">
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="label" checked class="rounded border-slate-300"> Label</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="url" checked class="rounded border-slate-300"> Url</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="icon" checked class="rounded border-slate-300"> Icon</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="parent_id" checked class="rounded border-slate-300"> Parent</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="sort_order" checked class="rounded border-slate-300"> Sort Order</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="permission_key" checked class="rounded border-slate-300"> Permission Key</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="is_active" checked class="rounded border-slate-300"> Is Active</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="created_by" checked class="rounded border-slate-300"> Createdby</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="updated_by" checked class="rounded border-slate-300"> Updatedby</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="created_at" checked class="rounded border-slate-300"> Created At</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="updated_at" checked class="rounded border-slate-300"> Updated At</label>
    </div>
    <input type="hidden" name="period" value="{{ request('period', 'all') }}">
    <input type="hidden" name="q" value="{{ request('q', '') }}">
    <div class="flex items-center gap-2">
      <button formaction="{{ route('nav_pages.export.csv') }}" class="bg-indigo-600 text-white px-4 py-1.5 rounded-md text-sm flex items-center gap-2"><i class="fa-solid fa-file-csv"></i> Export CSV</button>
      <button formaction="{{ route('nav_pages.export.pdf') }}" class="bg-slate-600 text-white px-4 py-1.5 rounded-md text-sm flex items-center gap-2"><i class="fa-solid fa-file-pdf"></i> Export PDF</button>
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
<thead class="bg-slate-50"><tr><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Label</th><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Url</th><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Sort Order</th><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Is Active</th><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Createdby</th><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Updatedby</th><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Created At</th><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Updated At</th><th class="px-4 py-2"></th></tr></thead>
<tbody class="divide-y divide-slate-100">
@forelse($items as $row)
<tr><td class='px-4 py-2 text-sm text-slate-700'>{{ $row->label }}</td><td class='px-4 py-2 text-sm text-slate-700'>{{ $row->url }}</td><td class='px-4 py-2 text-sm text-slate-700'>{{ $row->sort_order }}</td><td class='px-4 py-2 text-sm text-slate-700'>{{ $row->is_active ? 'Yes' : 'No' }}</td><td class='px-4 py-2 text-sm text-slate-700'>{{ $row->createdBy?->name ?? '-' }}</td><td class='px-4 py-2 text-sm text-slate-700'>{{ $row->updatedBy?->name ?? '-' }}</td><td class='px-4 py-2 text-sm text-slate-500'>{{ $row->created_at?->format('d M Y H:i') ?? '-' }}</td><td class='px-4 py-2 text-sm text-slate-500'>{{ $row->updated_at?->format('d M Y H:i') ?? '-' }}</td><td class="px-4 py-2 text-right text-sm space-x-3 whitespace-nowrap">
<button type="button" title="View" onclick='openViewModal("nav_pages-modal", "nav_pages-form", @json($row))' class="text-slate-500 hover:text-slate-700"><i class="fa-solid fa-eye"></i></button>
<button type="button" title="Edit" onclick='openEditModal("nav_pages-modal", "nav_pages-form", "{{ route('nav_pages.update', $row->id) }}", @json($row))' class="text-indigo-600 hover:text-indigo-800"><i class="fa-solid fa-pen"></i></button>
<form method="POST" action="{{ route('nav_pages.destroy', $row->id) }}" class="inline" data-confirm="Delete this record?">
@csrf @method('DELETE')
<button title="Delete" class="text-red-600 hover:text-red-800"><i class="fa-solid fa-trash"></i></button>
</form>
</td></tr>
@empty
<tr><td colspan="9" class="px-4 py-6 text-center text-sm text-slate-400">No records yet.</td></tr>
@endforelse
</tbody>
</table>
</div>
<div class="mt-4">@include('partials.table-pagination', ['paginator' => $items])</div>

<div id="nav_pages-modal" class="fixed inset-0 bg-black/40 hidden items-center justify-center z-30 p-4">
  <div class="bg-white rounded-xl max-w-2xl w-full max-h-[90vh] overflow-y-auto p-6">
    <div class="flex justify-between items-center mb-4">
      <h2 id="nav_pages-modal-title" class="font-semibold text-lg flex items-center gap-2"><i class="fa-solid fa-bars text-indigo-500"></i> New Nav Page</h2>
      <button type="button" onclick="closeModal('nav_pages-modal')" class="text-slate-400 text-xl leading-none">&times;</button>
    </div>
    <form id="nav_pages-form" method="POST" action="{{ route('nav_pages.store') }}" class="space-y-4">
      @csrf
      <input type="hidden" name="_method" value="POST">
      <div>
  <label class="block text-sm font-medium text-slate-700 mb-1">Label</label>
  <input type="text" name="label" class="w-full rounded-md border-slate-300 shadow-sm" required>
</div>
<div>
  <label class="block text-sm font-medium text-slate-700 mb-1">Url</label>
  <input type="text" name="url" class="w-full rounded-md border-slate-300 shadow-sm" required>
</div>
<div>
  <label class="block text-sm font-medium text-slate-700 mb-1">Icon</label>
  <input type="text" name="icon" class="w-full rounded-md border-slate-300 shadow-sm" required>
</div>
<div>
  <label class="block text-sm font-medium text-slate-700 mb-1">Parent Id</label>
  <select name="parent_id" class="w-full rounded-md border-slate-300 shadow-sm" >
    <option value="">-- Select Parent Id --</option>
    @foreach($parent_options as $opt)
    <option value="{{ $opt->id }}">{{ $opt->label }}</option>
    @endforeach
  </select>
</div>
<div>
  <label class="block text-sm font-medium text-slate-700 mb-1">Sort Order</label>
  <input type="number" name="sort_order" class="w-full rounded-md border-slate-300 shadow-sm" required>
</div>
<div>
  <label class="block text-sm font-medium text-slate-700 mb-1">Permission Key</label>
  <input type="text" name="permission_key" class="w-full rounded-md border-slate-300 shadow-sm" required>
</div>
<div class="flex items-center gap-2">
  <input type="hidden" name="is_active" value="0">
  <input type="checkbox" name="is_active" value="1" class="rounded border-slate-300">
  <label class="text-sm font-medium text-slate-700">Is Active</label>
</div>
      <div class="pt-2 flex items-center gap-2">
        <button type="submit" class="bg-indigo-600 text-white px-4 py-2 rounded-md text-sm hover:bg-indigo-700 flex items-center gap-2"><i class="fa-solid fa-check"></i> Save</button>
        <button type="button" onclick="closeModal('nav_pages-modal')" class="text-sm text-slate-500">Cancel</button>
      </div>
    </form>
  </div>
</div>
@endsection
