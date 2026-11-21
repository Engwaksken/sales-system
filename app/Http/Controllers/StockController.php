<?php

namespace App\Http\Controllers;

use App\Services\StockService;
use App\Models\Stock;
use App\Models\Branch;
use App\Models\Product;
use App\Models\Supplier;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Support\ExportsCsv;
use Illuminate\Http\Request;

class StockController extends Controller
{
    use ExportsCsv;

    /** Ported from stock_pdf.php / export_stock_pdf.php. */
    public function reportPdf()
    {
        $rows = Stock::with(['product', 'supplier'])->latest()->get();

        $options = new Options();
        $options->set('isRemoteEnabled', true);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(view('stock.report-pdf', [
            'rows' => $rows,
            'generatedBy' => Auth::user()?->name ?? 'System',
        ])->render());
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        return $dompdf->stream('stock-report-'.now()->format('Ymd').'.pdf');
    }

    /** Product and branch filters shared by the list and its exports. */
    private function applyStockFilters($query, Request $request)
    {
        if ($request->filled('period') && $request->period !== 'all') {
            $query = $this->applyPeriod($query, $request->period, 'created_at');
        }
        if ($request->filled('product_id')) {
            $query->where('product_id', $request->integer('product_id'));
        }
        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->integer('branch_id'));
        }
        // Dashboard "Low Stock" card.
        if ($request->boolean('low')) {
            $query->where('quantity', '<=', 5);
        }

        return $query;
    }

    public function index(Request $request)
    {
        $query = $this->applyStockFilters(Stock::query()->with(['product', 'branch', 'createdBy', 'updatedBy']), $request);
        $totals = (clone $query)->reorder()->toBase()
            ->selectRaw('COALESCE(SUM(total_stock), 0) as total_stock, COALESCE(SUM(quantity), 0) as quantity, COALESCE(SUM(quantity * cost_price), 0) as value')
            ->first();
        $stock = $query->latest()->paginate($this->perPage($request))->withQueryString();
        $stat1 = (clone $query)->reorder()->where('quantity', '<=', 5)->count();
        $stat2 = 'UGX '.number_format((float) $totals->value, 0);
        $periodStats = $this->periodStats(Stock::class, 'created_at', 'selling_price');
        $supplier_options = Supplier::orderBy('id')->get();
        $product_options = Product::orderBy('id')->get();
        $branch_options = Branch::orderBy('id')->get();
        return view('stock.index', ['items' => $stock, 'supplier_options' => $supplier_options, 'product_options' => $product_options, 'branch_options' => $branch_options, 'stat1' => $stat1, 'stat2' => $stat2, 'totals' => $totals, 'periodStats' => $periodStats]);
    }

    public function lookupBarcode(Request $request)
    {
        abort_unless(\App\Http\Middleware\CheckPermission::allows(Auth::user(), 'manage_stock'), 403);

        $validated = $request->validate([
            'barcode' => ['required', 'string', 'max:100'],
        ]);

        $product = Product::query()->where('barcode', $validated['barcode'])->first();

        if (! $product) {
            return response()->json(['message' => 'No product found for this barcode.'], 404);
        }

        return response()->json($product->only(['id', 'name', 'sku', 'barcode', 'image_url', 'is_active']));
    }

    public function exportCsv(Request $request)
    {
        $allColumns = ['supplier_id', 'product_id', 'branch_id', 'total_stock', 'quantity', 'unit_type', 'cost_price', 'expiry_date', 'selling_price', 'stock_date', 'created_by', 'updated_by', 'created_at', 'updated_at'];
        $columns = $request->query('columns', $allColumns);
        $columns = array_values(array_intersect($allColumns, $columns));
        if (empty($columns)) { $columns = $allColumns; }
        $query = $this->applyStockFilters(Stock::query(), $request);
        $rows = $query->with(['supplier', 'product', 'branch'])->get();
        $data = $rows->map(function ($row) use ($columns) {
            $out = [];
            foreach ($columns as $col) {
                if ($col === 'supplier_id') { $out[] = $row->supplier?->name ?? $row->supplier_id; continue; }
                if ($col === 'product_id') { $out[] = $row->product?->name ?? $row->product_id; continue; }
                if ($col === 'branch_id') { $out[] = $row->branch?->name ?? $row->branch_id; continue; }
                if ($col === 'stock_date') { $out[] = $row->stock_date?->format('Y-m-d H:i'); continue; }
                $out[] = $row->{$col};
            }
            return $out;
        });
        $headers = array_map(fn ($c) => str($c)->replace('_id', '')->replace('_', ' ')->title()->toString(), $columns);
        return $this->csvResponse('stock-'.now()->format('Ymd').'.csv', $headers, $data);
    }

    public function exportPdf(Request $request)
    {
        $allColumns = ['supplier_id', 'product_id', 'branch_id', 'total_stock', 'quantity', 'unit_type', 'cost_price', 'expiry_date', 'selling_price', 'stock_date', 'created_by', 'updated_by', 'created_at', 'updated_at'];
        $columns = $request->query('columns', $allColumns);
        $columns = array_values(array_intersect($allColumns, $columns));
        if (empty($columns)) { $columns = $allColumns; }
        $query = $this->applyStockFilters(Stock::query(), $request);
        $rows = $query->with(['supplier', 'product', 'branch'])->get();
        $data = $rows->map(function ($row) use ($columns) {
            $out = [];
            foreach ($columns as $col) {
                if ($col === 'supplier_id') { $out[] = $row->supplier?->name ?? $row->supplier_id; continue; }
                if ($col === 'product_id') { $out[] = $row->product?->name ?? $row->product_id; continue; }
                if ($col === 'branch_id') { $out[] = $row->branch?->name ?? $row->branch_id; continue; }
                if ($col === 'stock_date') { $out[] = $row->stock_date?->format('Y-m-d H:i'); continue; }
                $out[] = $row->{$col};
            }
            return $out;
        });
        $headers = array_map(fn ($c) => str($c)->replace('_id', '')->replace('_', ' ')->title()->toString(), $columns);
        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', true);
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml(view('partials.export-pdf', ['title' => 'Stock', 'headers' => $headers, 'rows' => $data, 'generatedBy' => auth()->user()?->name ?? 'System'])->render());
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();
        return $dompdf->stream('stock-'.now()->format('Ymd').'.pdf');
    }

    public function store(Request $request)
    {
        if ($request->has('items')) {
            $validated = $request->validate([
                'items' => 'required|array|min:1',
                'items.*.supplier_id' => 'nullable|exists:suppliers,id',
                'items.*.product_id' => 'required|exists:products,id',
                'items.*.branch_ids' => 'required|array|min:1',
                // No "distinct" here: it would compare branches across rows, not within one.
                'items.*.branch_ids.*' => 'integer|exists:branches,id',
                'items.*.total_stock' => 'required|numeric|min:0',
                'items.*.quantity' => 'required|numeric|min:0',
                'items.*.unit_type' => 'nullable|string|max:100',
                'items.*.cost_price' => 'nullable|numeric|min:0',
                'items.*.expiry_date' => 'nullable|date',
                'items.*.selling_price' => 'nullable|numeric|min:0',
                'items.*.stock_date' => 'nullable|date',
            ], ['items.*.branch_ids.required' => 'Select at least one branch.'], [
                'items.*.supplier_id' => 'supplier', 'items.*.product_id' => 'product', 'items.*.total_stock' => 'total stock',
                'items.*.quantity' => 'quantity', 'items.*.unit_type' => 'unit type', 'items.*.cost_price' => 'cost price',
                'items.*.expiry_date' => 'expiry date', 'items.*.selling_price' => 'selling price', 'items.*.stock_date' => 'stock date',
            ]);
            DB::transaction(function () use ($validated) {
                foreach ($validated['items'] as $item) {
                    $branchIds = array_values(array_unique(array_map('intval', $item['branch_ids'])));
                    unset($item['branch_ids']);
                    app(StockService::class)->receive($item, $branchIds);
                }
            });
            return redirect()->route('stock.index')->with('status', count($validated['items']).' stock entries saved successfully.');
        }
        $validated = $request->validate([
            'supplier_id' => 'nullable|exists:suppliers,id',
            'product_id' => 'required|exists:products,id',
            // New stock form sends several branches; a single branch_id is still accepted.
            'branch_ids' => 'required_without:branch_id|array|min:1',
            'branch_ids.*' => 'integer|distinct|exists:branches,id',
            'branch_id' => 'nullable|exists:branches,id',
            'total_stock' => 'required|numeric',
            'quantity' => 'required|numeric',
            'unit_type' => 'nullable',
            'cost_price' => 'nullable|numeric|min:0',
            'expiry_date' => 'nullable|date',
            'selling_price' => 'nullable|numeric|min:0',
            'stock_date' => 'nullable|date',
        ], ['branch_ids.required_without' => 'Select at least one branch.']);

        $branchIds = array_map('intval', $validated['branch_ids'] ?? [$validated['branch_id']]);
        unset($validated['branch_ids'], $validated['branch_id']);
        ['added' => $added, 'topped_up' => $toppedUp] = app(StockService::class)->receive($validated, $branchIds);

        $message = count($branchIds) === 1
            ? ($toppedUp ? 'Stock topped up successfully.' : 'Stock created successfully.')
            : 'Stock saved to '.count($branchIds)." branches ({$added} new, {$toppedUp} topped up).";

        return redirect()->route('stock.index')->with('status', $message);
    }

    public function show(Stock $stock)
    {
        return view('stock.show', ['stock' => $stock]);
    }

    public function update(Request $request, Stock $stock)
    {
        $validated = $request->validate([
            'supplier_id' => 'nullable|exists:suppliers,id',
            'product_id' => 'sometimes|required|exists:products,id',
            'branch_id' => 'sometimes|required|exists:branches,id',
            'total_stock' => 'sometimes|required|numeric',
            'quantity' => 'sometimes|required|numeric',
            'unit_type' => 'nullable',
            'cost_price' => 'nullable|numeric|min:0',
            'expiry_date' => 'nullable|date',
            'selling_price' => 'nullable|numeric|min:0',
            'stock_date' => 'sometimes|nullable|date',
        ]);
        $stock->update($validated);
        return redirect()->route('stock.index')->with('status', 'Stock updated successfully.');
    }

    public function destroy(Stock $stock)
    {
        $stock->delete();
        return redirect()->route('stock.index')->with('status', 'Stock deleted.');
    }
}
