@if(!empty($periodStats))
@php
    $periodCards = [
        'today' => ['fa-sun', 'amber', 'Today'],
        'week' => ['fa-calendar-week', 'sky', 'This Week'],
        'month' => ['fa-calendar-days', 'violet', 'This Month'],
        'year' => ['fa-calendar', 'rose', 'This Year'],
    ];
    $currentPeriod = request('from') || request('to') ? null : request('period');
@endphp
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    @foreach($periodCards as $periodKey => [$periodIcon, $periodColor, $periodLabel])
        @php($periodActive = $currentPeriod === $periodKey)
        @include('partials.stat-card', [
            'icon' => $periodIcon,
            'color' => $periodColor,
            'label' => $periodLabel,
            'value' => $isMoney ? 'UGX '.number_format($periodStats[$periodKey], 0) : $periodStats[$periodKey],
            // Clicking the active period again clears it.
            'href' => request()->fullUrlWithQuery(['period' => $periodActive ? null : $periodKey, 'from' => null, 'to' => null, 'page' => null]),
            'active' => $periodActive,
        ])
    @endforeach
</div>
@endif
