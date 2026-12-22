@extends('layouts.app')
@section('title', 'Products')
@section('content')
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-xl font-semibold text-slate-800 flex min-w-0 items-center gap-2"><i class="fa-solid fa-box text-slate-400"></i> Products</h1>
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('bulk-upload.index') }}" class="text-sm text-slate-500 hover:text-slate-700"><i class="fa-solid fa-file-arrow-up"></i> Bulk Upload</a>
        @include('partials.import-button', ['module' => 'products'])
        <button type="button" onclick="openCreateModal('products-modal', 'products-form', '{{ route('products.store') }}')" class="bg-indigo-600 text-white px-4 py-2 rounded-md text-sm hover:bg-indigo-700 flex items-center gap-2"><i class="fa-solid fa-plus"></i> New Product</button>
    </div>
</div>
<div class="grid grid-cols-2 md:grid-cols-2 gap-4 mb-6">
@include('partials.stat-card', ['icon' => 'fa-box', 'color' => 'indigo', 'label' => 'Total Products', 'value' => $items->total()])
@include('partials.stat-card', ['icon' => 'fa-circle-check', 'color' => 'emerald', 'label' => 'Active', 'value' => $stat1, 'href' => request()->fullUrlWithQuery(['active' => request()->boolean('active') ? null : 1, 'page' => null]), 'active' => request()->boolean('active')])
</div>
@php
$isMoney = false;
@endphp
@include('partials.period-stats', ['periodStats' => $periodStats, 'isMoney' => $isMoney])
@include('partials.branch-supplier-stat-cards')
<div class="filter-toolbar">
@include('partials.business-filter-bar', [
    'searchPlaceholder' => 'Search products...',
    'clearRoute' => route('products.index'),
    'inToolbar' => true,
])
<div class="filter-toolbar__actions">
<details class="export-menu">
  <summary class="cursor-pointer px-4 py-2 text-sm text-slate-600 flex items-center gap-2 list-none">
    <i class="fa-solid fa-file-export"></i> Export <i class="fa-solid fa-chevron-down text-xs ml-1"></i>
  </summary>
  <form method="GET" action="{{ route('products.export.csv') }}" class="px-4 pb-4 pt-2 border-t border-slate-100">
    <div class="text-xs text-slate-400 mb-2">Select the columns to include:</div>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-2 mb-3 text-sm">
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="name" checked class="rounded border-slate-300"> Name</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="sku" checked class="rounded border-slate-300"> Sku</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="branch_id" checked class="rounded border-slate-300"> Branch</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="category_id" checked class="rounded border-slate-300"> Category</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="description" checked class="rounded border-slate-300"> Description</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="image_url" checked class="rounded border-slate-300"> Image Url</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="is_active" checked class="rounded border-slate-300"> Is Active</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="created_by" checked class="rounded border-slate-300"> Createdby</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="updated_by" checked class="rounded border-slate-300"> Updatedby</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="created_at" checked class="rounded border-slate-300"> Created At</label>
<label class="flex items-center gap-2"><input type="checkbox" name="columns[]" value="updated_at" checked class="rounded border-slate-300"> Updated At</label>
    </div>
    <input type="hidden" name="period" value="{{ request('period', 'all') }}">
    <input type="hidden" name="q" value="{{ request('q', '') }}">
    <input type="hidden" name="from" value="{{ request('from', '') }}">
    <input type="hidden" name="to" value="{{ request('to', '') }}">
    <input type="hidden" name="branch_id" value="{{ request('branch_id', '') }}">
    <input type="hidden" name="supplier_id" value="{{ request('supplier_id', '') }}">
    <div class="flex items-center gap-2">
      <button formaction="{{ route('products.export.csv') }}" class="bg-indigo-600 text-white px-4 py-1.5 rounded-md text-sm flex items-center gap-2"><i class="fa-solid fa-file-csv"></i> Export CSV</button>
      <button formaction="{{ route('products.export.pdf') }}" class="bg-slate-600 text-white px-4 py-1.5 rounded-md text-sm flex items-center gap-2"><i class="fa-solid fa-file-pdf"></i> Export PDF</button>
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
<thead class="bg-slate-50"><tr><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Name</th><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Sku</th><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Image</th><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Category</th><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Branch</th><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Is Active</th><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Createdby</th><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Updatedby</th><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Created At</th><th class='px-4 py-2 text-left text-xs font-semibold text-slate-500 uppercase'>Updated At</th><th class="px-4 py-2"></th></tr></thead>
<tbody class="divide-y divide-slate-100">
@forelse($items as $row)
<tr><td class='px-4 py-2 text-sm text-slate-700'>{{ $row->name }}</td><td class='px-4 py-2 text-sm text-slate-700'>{{ $row->sku }}</td>
<td class="px-4 py-2">
    @php($imageSrc = $row->image_preview_url)
    @if($imageSrc)
        <button type="button"
                title="View image"
                class="product-image-preview group relative block h-14 w-14 overflow-hidden rounded-lg border border-slate-200 bg-slate-50"
                data-src="{{ $imageSrc }}"
                data-name="{{ $row->name }}">
            <img src="{{ $imageSrc }}"
                 alt="{{ $row->name }}"
                 loading="lazy"
                 class="h-full w-full object-cover transition group-hover:scale-105"
                 onerror="this.closest('button').replaceWith(document.getElementById('product-image-missing').content.cloneNode(true))">
        </button>
    @else
        <div class="grid h-14 w-14 place-items-center rounded-lg border border-dashed border-slate-300 bg-slate-50 text-slate-300" title="No image">
            <i class="fa-solid fa-image"></i>
        </div>
    @endif
</td><td class='px-4 py-2 text-sm text-slate-700'>{{ $row->category?->category_name ?? '-' }}</td><td class='px-4 py-2 text-sm text-slate-700'>{{ $row->branch?->name ?? '-' }}</td><td class='px-4 py-2 text-sm text-slate-700'>{{ $row->is_active ? 'Yes' : 'No' }}</td><td class='px-4 py-2 text-sm text-slate-700'>{{ $row->createdBy?->name ?? '-' }}</td><td class='px-4 py-2 text-sm text-slate-700'>{{ $row->updatedBy?->name ?? '-' }}</td><td class='px-4 py-2 text-sm text-slate-500'>{{ $row->created_at?->format('d M Y H:i') ?? '-' }}</td><td class='px-4 py-2 text-sm text-slate-500'>{{ $row->updated_at?->format('d M Y H:i') ?? '-' }}</td><td class="px-4 py-2 text-right text-sm space-x-3 whitespace-nowrap">
<button type="button" title="View" onclick='openViewModal("products-modal", "products-form", @json($row->toArray() + ['branch_ids' => $row->product_branches->pluck('branch_id'), 'image_preview_url' => $row->image_preview_url]))' class="text-slate-500 hover:text-slate-700"><i class="fa-solid fa-eye"></i></button>
<button type="button" title="Edit" onclick='openEditModal("products-modal", "products-form", "{{ route('products.update', $row->id) }}", @json($row->toArray() + ['branch_ids' => $row->product_branches->pluck('branch_id'), 'image_preview_url' => $row->image_preview_url]))' class="text-indigo-600 hover:text-indigo-800"><i class="fa-solid fa-pen"></i></button>
<form method="POST" action="{{ route('products.destroy', $row->id) }}" class="inline" data-confirm="Delete this record?">
@csrf @method('DELETE')
<button title="Delete" class="text-red-600 hover:text-red-800"><i class="fa-solid fa-trash"></i></button>
</form>
</td></tr>
@empty
<tr><td colspan="11" class="px-4 py-6 text-center text-sm text-slate-400">No records yet.</td></tr>
@endforelse
</tbody>
</table>
</div>
<div class="mt-4">{{ $items->links() }}</div>

<div id="products-modal" class="fixed inset-0 bg-black/40 hidden items-center justify-center z-30 p-4">
  <div class="bg-white rounded-xl max-w-2xl w-full max-h-[90vh] overflow-y-auto p-6">
    <div class="flex justify-between items-center mb-4">
      <h2 id="products-modal-title" class="font-semibold text-lg flex items-center gap-2"><i class="fa-solid fa-box text-indigo-500"></i> New Product</h2>
      <button type="button" onclick="closeModal('products-modal')" class="text-slate-400 text-xl leading-none">&times;</button>
    </div>
    <form id="products-form" data-batch="Product" data-batch-label="name" method="POST" action="{{ route('products.store') }}" class="space-y-4" enctype="multipart/form-data">
      @csrf
      <input type="hidden" name="_method" value="POST">
      <div class="flex gap-1 border-b border-slate-200" role="tablist" aria-label="Product form sections">
        <button type="button" role="tab" id="product-tab-details" aria-controls="product-panel-details" aria-selected="true" data-product-tab="details" class="border-b-2 border-indigo-600 px-3 py-2 text-sm font-medium text-indigo-700">Details</button>
        <button type="button" role="tab" id="product-tab-availability" aria-controls="product-panel-availability" aria-selected="false" data-product-tab="availability" class="border-b-2 border-transparent px-3 py-2 text-sm font-medium text-slate-500">Availability</button>
        <button type="button" role="tab" id="product-tab-media" aria-controls="product-panel-media" aria-selected="false" data-product-tab="media" class="border-b-2 border-transparent px-3 py-2 text-sm font-medium text-slate-500">Image & status</button>
      </div>
      <section id="product-panel-details" role="tabpanel" aria-labelledby="product-tab-details" data-product-panel="details" class="space-y-4">
      <div>
  <label class="block text-sm font-medium text-slate-700 mb-1">Name</label>
  <input type="text" name="name" class="w-full rounded-md border-slate-300 shadow-sm" required>
</div>
<div>
  <label class="block text-sm font-medium text-slate-700 mb-1">Sku</label>
  <input type="text" name="sku" class="w-full rounded-md border-slate-300 shadow-sm" >
</div>
<div>
  <label class="block text-sm font-medium text-slate-700 mb-1" for="product-barcode">Barcode</label>
  <div class="flex gap-2">
    <input id="product-barcode" type="text" name="barcode" autocomplete="off"
           placeholder="Scan or type barcode" class="min-w-0 flex-1 rounded-md border-slate-300 shadow-sm">
    <button type="button" id="start-product-barcode-camera" class="shrink-0 rounded-md border border-slate-300 px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">
      <i class="fa-solid fa-camera mr-1" aria-hidden="true"></i>Use camera
    </button>
  </div>
  <p class="mt-1 text-xs text-slate-400">Use a camera or click the field and scan with a USB/Bluetooth barcode scanner.</p>
  <div id="product-barcode-camera-wrap" class="mt-3 hidden">
    <video id="product-barcode-video" class="max-h-64 w-full rounded-lg bg-black" muted playsinline></video>
    <div class="mt-2 flex items-center gap-3">
      <p id="product-barcode-camera-status" class="text-xs text-slate-500" role="status" aria-live="polite">Starting camera...</p>
      <button type="button" id="stop-product-barcode-camera" class="ml-auto text-xs text-red-600 hover:text-red-800">Stop camera</button>
    </div>
  </div>
</div>
<div>
  <label class="block text-sm font-medium text-slate-700 mb-1">Category Name</label>
  <select name="category_id" class="w-full rounded-md border-slate-300 shadow-sm" >
    <option value="">-- Select Category Name --</option>
    @foreach($category_options as $opt)
    <option value="{{ $opt->id }}">{{ $opt->category_name }}</option>
    @endforeach
  </select>
</div>
<div>
  <label class="block text-sm font-medium text-slate-700 mb-1">Description</label>
  <textarea name="description" rows="3" class="w-full rounded-md border-slate-300 shadow-sm" ></textarea>
</div>
      </section>
      <section id="product-panel-availability" role="tabpanel" aria-labelledby="product-tab-availability" data-product-panel="availability" class="hidden space-y-4" hidden>
<div class="md:col-span-2">
  <input type="hidden" name="branch_ids_submitted" value="1">
  @include('partials.branch-checklist', ['branches' => $branch_options, 'label' => 'Available in branches',
      'hint' => 'Add stock for each branch on the Stock page (New Stock lets you pick several branches at once).'])
</div>
<div>
  <label class="block text-sm font-medium text-slate-700 mb-1">Home branch</label>
  <select name="branch_id" class="w-full rounded-md border-slate-300 shadow-sm" >
    <option value="">-- Select Branch Name --</option>
    @foreach($branch_options as $opt)
    <option value="{{ $opt->id }}">{{ $opt->name }}</option>
    @endforeach
  </select>
</div>
      </section>
      <section id="product-panel-media" role="tabpanel" aria-labelledby="product-tab-media" data-product-panel="media" class="hidden space-y-4" hidden>
<div>
  <label class="block text-sm font-medium text-slate-700 mb-1">Product Image</label>
  <input type="file" name="image" accept="image/*" class="w-full rounded-md border-slate-300 shadow-sm text-sm">
  <p class="text-xs text-slate-400 mt-1">Leave blank to keep the current image when editing.</p>
  <div id="product-current-image-wrap" class="mt-3 hidden">
      <div class="mb-1 text-xs font-semibold text-slate-500">Current Image Preview</div>
      <img id="product-current-image"
           src=""
           alt="Current product image"
           class="h-28 w-28 rounded-xl border border-slate-200 object-cover">
  </div>
</div>
<div class="flex items-center gap-2">
  <input type="hidden" name="is_active" value="0">
  <input type="checkbox" name="is_active" value="1" class="rounded border-slate-300">
  <label class="text-sm font-medium text-slate-700">Is Active</label>
</div>
      </section>
      <div class="pt-2 flex items-center gap-2">
        <button type="submit" class="bg-indigo-600 text-white px-4 py-2 rounded-md text-sm hover:bg-indigo-700 flex items-center gap-2"><i class="fa-solid fa-check"></i> Save</button>
        <button type="button" onclick="closeModal('products-modal')" class="text-sm text-slate-500">Cancel</button>
      </div>
    </form>
  </div>
</div>

<template id="product-image-missing">
    <div class="grid h-14 w-14 place-items-center rounded-lg border border-dashed border-amber-300 bg-amber-50 text-amber-400" title="Image file not found">
        <i class="fa-solid fa-image"></i>
    </div>
</template>

<div id="product-image-modal"
     class="fixed inset-0 z-[100] hidden items-center justify-center bg-slate-950/70 p-4">
    <div class="relative max-h-[90vh] max-w-4xl overflow-hidden rounded-2xl bg-white p-3 shadow-2xl">
        <button type="button"
                id="productImageClose"
                class="absolute right-4 top-4 z-10 grid h-9 w-9 place-items-center rounded-full bg-black/60 text-white">
            <i class="fa-solid fa-xmark"></i>
        </button>
        <img id="productImageLarge" src="" alt=""
             class="max-h-[82vh] max-w-full rounded-xl object-contain">
        <div id="productImageCaption" class="px-2 py-2 text-center text-sm font-bold text-slate-700"></div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const productTabs = [...document.querySelectorAll('[data-product-tab]')];
    const productPanels = [...document.querySelectorAll('[data-product-panel]')];
    productTabs.forEach(tab => { tab.tabIndex = tab.getAttribute('aria-selected') === 'true' ? 0 : -1; });
    productTabs.forEach(tab => tab.addEventListener('click', () => {
        const selected = tab.dataset.productTab;
        productTabs.forEach(item => {
            const active = item === tab;
            item.setAttribute('aria-selected', String(active));
            item.tabIndex = active ? 0 : -1;
            item.classList.toggle('border-indigo-600', active);
            item.classList.toggle('text-indigo-700', active);
            item.classList.toggle('border-transparent', !active);
            item.classList.toggle('text-slate-500', !active);
        });
        productPanels.forEach(panel => {
            const active = panel.dataset.productPanel === selected;
            panel.hidden = !active;
            panel.classList.toggle('hidden', !active);
        });
    }));

    const barcodeInput = document.getElementById('product-barcode');
    const cameraWrap = document.getElementById('product-barcode-camera-wrap');
    const video = document.getElementById('product-barcode-video');
    const cameraStatus = document.getElementById('product-barcode-camera-status');
    let cameraStream = null;
    let scanFrame = null;
    let scanning = false;

    function stopBarcodeCamera() {
        scanning = false;
        if (scanFrame !== null) cancelAnimationFrame(scanFrame);
        scanFrame = null;
        cameraStream?.getTracks().forEach(track => track.stop());
        cameraStream = null;
        if (video) video.srcObject = null;
        cameraWrap?.classList.add('hidden');
    }

    document.getElementById('stop-product-barcode-camera')?.addEventListener('click', stopBarcodeCamera);
    document.getElementById('start-product-barcode-camera')?.addEventListener('click', async () => {
        if (!('BarcodeDetector' in window) || !navigator.mediaDevices?.getUserMedia) {
            appAlert('Camera barcode scanning is not supported by this browser. Use a USB/Bluetooth scanner or type the barcode.');
            return;
        }
        try {
            cameraWrap.classList.remove('hidden');
            cameraStatus.textContent = 'Starting camera...';
            cameraStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
            video.srcObject = cameraStream;
            await video.play();
            const detector = new BarcodeDetector();
            scanning = true;
            cameraStatus.textContent = 'Point the camera at a barcode.';
            const detect = async () => {
                if (!scanning) return;
                try {
                    const codes = await detector.detect(video);
                    if (codes.length && codes[0].rawValue) {
                        barcodeInput.value = codes[0].rawValue;
                        barcodeInput.dispatchEvent(new Event('input', { bubbles: true }));
                        cameraStatus.textContent = 'Barcode captured.';
                        stopBarcodeCamera();
                        barcodeInput.focus();
                        return;
                    }
                } catch (error) {
                    cameraStatus.textContent = 'Could not read barcode. Try adjusting the camera position.';
                }
                scanFrame = requestAnimationFrame(detect);
            };
            detect();
        } catch (error) {
            stopBarcodeCamera();
            appAlert('Could not access the camera. Check browser permissions and use a secure (HTTPS) connection.');
        }
    });

    const modal = document.getElementById('product-image-modal');
    const image = document.getElementById('productImageLarge');
    const caption = document.getElementById('productImageCaption');

    // Delegated so it keeps working for rows whose thumbnail was swapped out.
    document.addEventListener('click', event => {
        const button = event.target.closest('.product-image-preview');
        if (!button || !modal) return;
        image.src = button.dataset.src || '';
        image.alt = button.dataset.name || 'Product image';
        caption.textContent = button.dataset.name || 'Product Image';
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    });

    function closeImage() {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        image.src = '';
    }

    document.getElementById('productImageClose')?.addEventListener('click', closeImage);
    modal?.addEventListener('click', event => {
        if (event.target === modal) closeImage();
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && modal && !modal.classList.contains('hidden')) closeImage();
    });

    // "Current Image Preview" inside the create/edit/view modal.
    const currentWrap = document.getElementById('product-current-image-wrap');
    const currentImage = document.getElementById('product-current-image');
    function setCurrentImage(src) {
        if (!currentWrap || !currentImage) return;
        currentImage.onerror = () => currentWrap.classList.add('hidden');
        currentImage.src = src || '';
        currentWrap.classList.toggle('hidden', !src);
    }
    const isProductForm = formId => formId === 'products-form';
    const baseEdit = window.openEditModal;
    const baseView = window.openViewModal;
    const baseCreate = window.openCreateModal;
    window.openEditModal = function (modalId, formId, url, data) {
        baseEdit(modalId, formId, url, data);
        if (isProductForm(formId)) setCurrentImage(data?.image_preview_url);
    };
    window.openViewModal = function (modalId, formId, data) {
        baseView(modalId, formId, data);
        if (isProductForm(formId)) setCurrentImage(data?.image_preview_url);
    };
    window.openCreateModal = function (modalId, formId, url) {
        baseCreate(modalId, formId, url);
        if (isProductForm(formId)) setCurrentImage(null);
    };
})();
</script>
@endpush
