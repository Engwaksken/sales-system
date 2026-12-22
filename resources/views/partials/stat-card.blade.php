@php
    $color = $color ?? 'indigo';
    // Every card is a link. Without an explicit target it opens the page's
    // unfiltered list, which is what a "total" card stands for.
    $href = $href ?? url()->current();
    $active = $active ?? false;
    $title = $title ?? ($active ? 'Showing '.$label.' (click to clear)' : 'Show '.$label);
@endphp
<a href="{{ $href }}" title="{{ $title }}" @if($active) aria-current="true" @endif
   class="stat-card bg-white rounded-lg shadow p-4 flex items-center gap-4 cursor-pointer focus:outline-none focus:ring-2 focus:ring-{{ $color }}-300 {{ $active ? 'ring-2 ring-'.$color.'-400' : 'hover:ring-1 hover:ring-'.$color.'-200' }}">
    <div class="w-11 h-11 rounded-lg bg-{{ $color }}-50 text-{{ $color }}-600 flex items-center justify-center text-lg flex-shrink-0">
        <i class="fa-solid {{ $icon }}"></i>
    </div>
    <div class="min-w-0 flex-1">
        <div class="text-xs text-slate-400 uppercase truncate">{{ $label }}</div>
        <div class="text-xl font-semibold text-slate-800 truncate">{{ $value }}</div>
    </div>
    <i class="fa-solid fa-chevron-right text-xs text-slate-300 flex-shrink-0" aria-hidden="true"></i>
</a>
