<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Supplier;
use App\Models\Branch;
use App\Models\Category;
use App\Support\ExportsCsv;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductsController extends Controller
{
    use ExportsCsv;

    public function index(Request $request)
    {
        $query = Product::query()->with(['branch', 'category', 'product_branches:id,product_id,branch_id']);
        if ($request->filled('period') && $request->period !== 'all') {
            $query = $this->applyPeriod($query, $request->period, 'created_at');
        }
        $query = $this->applySearch($query, (string) $request->query('q', ''), ['name', 'sku', 'description']);
        $query = $this->applyActiveFilter($query, $request);
        $products = $query->latest()->paginate(20)->withQueryString();
        $stat1 = Product::where('is_active', true)->count();
        $periodStats = $this->periodStats(Product::class, 'created_at');
        $branch_options = Branch::orderBy('name')->get();
        $category_options = Category::orderBy('category_name')->get();
        return view('products.index', [
            'items' => $products,
            'branch_options' => $branch_options,
            'category_options' => $category_options,
            'stat1' => $stat1,
            'periodStats' => $periodStats,
            // Branch / supplier / filtered / all cards (partials.branch-supplier-stat-cards).
            'branchStat' => $branch_options->count(),
            'supplierStat' => Supplier::count(),
            'filteredStat' => $products->total(),
            'totalStat' => Product::count(),
            'filteredStatLabel' => 'Filtered Products',
            'totalStatLabel' => 'All Products',
        ]);
    }

    public function exportCsv(Request $request)
    {
        $allColumns = ['name', 'sku', 'branch_id', 'category_id', 'description', 'image_url', 'is_active', 'created_by', 'updated_by', 'created_at', 'updated_at'];
        $columns = $request->query('columns', $allColumns);
        $columns = array_values(array_intersect($allColumns, $columns));
        if (empty($columns)) { $columns = $allColumns; }
        $query = Product::query();
        if ($request->filled('period') && $request->period !== 'all') {
            $query = $this->applyPeriod($query, $request->period, 'created_at');
        }
        $query = $this->applySearch($query, (string) $request->query('q', ''), ['name', 'sku', 'description']);
        $rows = $query->with(['branch', 'category'])->get();
        $data = $rows->map(function ($row) use ($columns) {
            $out = [];
            foreach ($columns as $col) {
                if ($col === 'branch_id') { $out[] = $row->branch?->name ?? $row->branch_id; continue; }
                if ($col === 'category_id') { $out[] = $row->category?->category_name ?? $row->category_id; continue; }
                $out[] = $row->{$col};
            }
            return $out;
        });
        $headers = array_map(fn ($c) => str($c)->replace('_id', '')->replace('_', ' ')->title()->toString(), $columns);
        return $this->csvResponse('products-'.now()->format('Ymd').'.csv', $headers, $data);
    }

    public function exportPdf(Request $request)
    {
        $allColumns = ['name', 'sku', 'branch_id', 'category_id', 'description', 'image_url', 'is_active', 'created_by', 'updated_by', 'created_at', 'updated_at'];
        $columns = $request->query('columns', $allColumns);
        $columns = array_values(array_intersect($allColumns, $columns));
        if (empty($columns)) { $columns = $allColumns; }
        $query = Product::query();
        if ($request->filled('period') && $request->period !== 'all') {
            $query = $this->applyPeriod($query, $request->period, 'created_at');
        }
        $query = $this->applySearch($query, (string) $request->query('q', ''), ['name', 'sku', 'description']);
        $rows = $query->with(['branch', 'category'])->get();
        $data = $rows->map(function ($row) use ($columns) {
            $out = [];
            foreach ($columns as $col) {
                if ($col === 'branch_id') { $out[] = $row->branch?->name ?? $row->branch_id; continue; }
                if ($col === 'category_id') { $out[] = $row->category?->category_name ?? $row->category_id; continue; }
                $out[] = $row->{$col};
            }
            return $out;
        });
        $headers = array_map(fn ($c) => str($c)->replace('_id', '')->replace('_', ' ')->title()->toString(), $columns);
        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', true);
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml(view('partials.export-pdf', ['title' => 'Products', 'headers' => $headers, 'rows' => $data, 'generatedBy' => auth()->user()?->name ?? 'System'])->render());
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();
        return $dompdf->stream('products-'.now()->format('Ymd').'.pdf');
    }

    public function store(Request $request)
    {
        if ($request->has('items')) {
            $validated = $request->validate([
                'items' => 'required|array|min:1',
                'items.*.name' => 'required|string|max:255',
                'items.*.sku' => 'nullable|string|max:100',
                'items.*.barcode' => 'nullable|string|max:100|distinct|unique:products,barcode',
                'items.*.branch_id' => 'nullable|exists:branches,id',
                'items.*.branch_ids' => 'nullable|array',
                // No "distinct" here: it would compare branches across rows, not within one.
                'items.*.branch_ids.*' => 'integer|exists:branches,id',
                'items.*.category_id' => 'nullable|exists:categories,id',
                'items.*.description' => 'nullable|string',
                'items.*.is_active' => 'boolean',
            ], [], ['items.*.name' => 'name', 'items.*.sku' => 'SKU', 'items.*.barcode' => 'barcode', 'items.*.branch_id' => 'home branch', 'items.*.category_id' => 'category']);
            DB::transaction(function () use ($validated) {
                foreach ($validated['items'] as $item) {
                    // Same branch rules as the single form: the checklist plus the home branch.
                    $branchIds = array_map('intval', $item['branch_ids'] ?? []);
                    unset($item['branch_ids']);
                    if (empty($item['branch_id']) && $branchIds) {
                        $item['branch_id'] = $branchIds[0];
                    }
                    $product = Product::create($item);
                    foreach (array_unique(array_filter([...$branchIds, (int) ($item['branch_id'] ?? 0)])) as $branchId) {
                        $product->product_branches()->firstOrCreate(['branch_id' => $branchId]);
                    }
                }
            });
            return redirect()->route('products.index')->with('status', count($validated['items']).' products created successfully.');
        }
        $validated = $request->validate([
            'name' => 'required',
            'sku' => 'nullable',
            'barcode' => 'nullable|string|max:100|unique:products,barcode',
            'branch_id' => 'nullable|exists:branches,id',
            'category_id' => 'nullable|exists:categories,id',
            'description' => 'nullable',
            'is_active' => 'boolean',
            'image' => 'nullable|image|max:4096',
            'branch_ids' => 'nullable|array',
            'branch_ids.*' => 'integer|distinct|exists:branches,id',
        ]);
        if ($request->hasFile('image')) {
            $validated['image_url'] = $request->file('image')->store('products', 'public');
        }
        unset($validated['image'], $validated['branch_ids']);
        $product = Product::create($validated);
        $this->syncBranches($product, $request);
        return redirect()->route('products.index')->with('status', 'Product created successfully.');
    }

    public function show(Product $product)
    {
        return view('products.show', ['product' => $product]);
    }

    public function update(Request $request, Product $product)
    {
        $validated = $request->validate([
            'name' => 'sometimes|required',
            'sku' => 'nullable',
            'barcode' => 'nullable|string|max:100|unique:products,barcode,'.$product->id,
            'branch_id' => 'nullable|exists:branches,id',
            'category_id' => 'nullable|exists:categories,id',
            'description' => 'nullable',
            'is_active' => 'boolean',
            'image' => 'nullable|image|max:4096',
            'branch_ids' => 'nullable|array',
            'branch_ids.*' => 'integer|distinct|exists:branches,id',
        ]);
        if ($request->hasFile('image')) {
            $validated['image_url'] = $request->file('image')->store('products', 'public');
        }
        unset($validated['image'], $validated['branch_ids']);
        $product->update($validated);
        $this->syncBranches($product, $request);
        return redirect()->route('products.index')->with('status', 'Product updated successfully.');
    }

    /** Branches where the product is sold, from the form's branch checklist. */
    private function syncBranches(Product $product, Request $request): void
    {
        if (! $request->boolean('branch_ids_submitted')) {
            return; // older forms and API clients that do not send the checklist
        }
        $branchIds = array_map('intval', $request->input('branch_ids', []));

        DB::transaction(function () use ($product, $branchIds): void {
            $product->product_branches()->whereNotIn('branch_id', $branchIds ?: [0])->delete();
            foreach ($branchIds as $branchId) {
                $product->product_branches()->firstOrCreate(['branch_id' => $branchId]);
            }
            if (! $product->branch_id && $branchIds) {
                $product->update(['branch_id' => $branchIds[0]]);
            }
        });
    }

    public function destroy(Product $product)
    {
        $product->delete();
        return redirect()->route('products.index')->with('status', 'Product deleted.');
    }
}
