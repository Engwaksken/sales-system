<div class="mb-6 grid grid-cols-2 gap-4 md:grid-cols-4">
    @include('partials.stat-card', [
        'icon' => 'fa-building',
        'color' => 'sky',
        'label' => 'Branches',
        'value' => $branchStat ?? 0,
        'href' => route('branches.index'),
    ])

    @include('partials.stat-card', [
        'icon' => 'fa-truck',
        'color' => 'amber',
        'label' => 'Suppliers',
        'value' => $supplierStat ?? 0,
        'href' => route('suppliers.index'),
    ])

    @include('partials.stat-card', [
        'icon' => 'fa-filter-circle-dollar',
        'color' => 'indigo',
        'label' => $filteredStatLabel ?? 'Filtered Records',
        'value' => $filteredStat ?? 0,
        'href' => request()->fullUrlWithQuery(['page' => null]),
    ])

    @include('partials.stat-card', [
        'icon' => 'fa-database',
        'color' => 'emerald',
        'label' => $totalStatLabel ?? 'All Records',
        'value' => $totalStat ?? 0,
        'href' => url()->current(),
    ])
</div>
