{{-- Three-dot menu holding a record's actions. Slot: links, buttons or forms with one button. --}}
@props(['label' => 'Actions'])
@php($menuId = 'row-actions-'.\Illuminate\Support\Str::random(10))
<button type="button" class="row-actions__trigger" popovertarget="{{ $menuId }}" title="{{ $label }}" aria-label="{{ $label }}"><i class="fa-solid fa-ellipsis-vertical" aria-hidden="true"></i></button>
<div id="{{ $menuId }}" popover class="row-actions__menu">
{{ $slot }}
</div>
