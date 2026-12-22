<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\RolePermission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ExpenseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Expense::query();
        $this->authorizeExpenses($request);
        $this->scopeBranch($query, $request);

        if ($request->filled('q')) {
            $search = trim((string) $request->q);

            $query->where(function ($q) use ($search) {
                foreach (['description', 'payee', 'vendor', 'reference_no', 'receipt_no'] as $column) {
                    if (Schema::hasColumn('expenses', $column)) {
                        $q->orWhere($column, 'like', '%'.$search.'%');
                    }
                }
            });
        }

        // Expense-date range, e.g. from the dashboard's "Month Expenses" card.
        // A malformed date is ignored, as on the sales and payments lists.
        foreach (['from' => '>=', 'to' => '<='] as $key => $operator) {
            $date = (string) $request->query($key, '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $query->whereDate('expense_date', $operator, $date);
            }
        }

        $items = $query->latest()->paginate(20);

        return response()->json([
            'data' => collect($items->items())->map(fn ($expense) => $this->payload($expense))->all(),
            'meta' => [
                'current_page' => $items->currentPage(),
                'last_page' => $items->lastPage(),
                'total' => $items->total(),
            ],
        ]);
    }

    public function show(Expense $expense): JsonResponse
    {
        $this->authorizeExpenses(request());
        $expense = $this->scopeBranch(Expense::query(), request())->whereKey($expense->getKey())->firstOrFail();
        return response()->json(['data' => $this->payload($expense)]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeExpenses($request);
        $data = $this->validateExpense($request);
        $this->enforceExpenseBranch($data, $request);
        $data = $this->filterColumns($data);

        if ($request->hasFile('receipt_image')) {
            $path = $request->file('receipt_image')->store('expense-receipts', 'local');

            foreach (['receipt_image', 'receipt_path', 'attachment', 'file_path'] as $column) {
                if (Schema::hasColumn('expenses', $column)) {
                    $data[$column] = $path;
                    break;
                }
            }
        }

        if (Schema::hasColumn('expenses', 'created_by')) {
            $data['created_by'] = $request->user()->id;
        }

        $expense = Expense::create($data);

        return response()->json([
            'message' => 'Expense saved successfully.',
            'data' => $this->payload($expense),
        ], 201);
    }

    public function update(Request $request, Expense $expense): JsonResponse
    {
        $this->authorizeExpenses($request);
        $expense = $this->scopeBranch(Expense::query(), $request)->whereKey($expense->getKey())->firstOrFail();
        $data = $this->filterColumns($this->validateExpense($request));
        $this->enforceExpenseBranch($data, $request);

        if ($request->hasFile('receipt_image')) {
            $path = $request->file('receipt_image')->store('expense-receipts', 'local');

            foreach (['receipt_image', 'receipt_path', 'attachment', 'file_path'] as $column) {
                if (Schema::hasColumn('expenses', $column)) {
                    $data[$column] = $path;
                    break;
                }
            }
        }

        if (Schema::hasColumn('expenses', 'updated_by')) {
            $data['updated_by'] = $request->user()->id;
        }

        $expense->update($data);

        return response()->json([
            'message' => 'Expense updated successfully.',
            'data' => $this->payload($expense->fresh()),
        ]);
    }

    public function destroy(Expense $expense): JsonResponse
    {
        $this->authorizeExpenses(request());
        $expense = $this->scopeBranch(Expense::query(), request())->whereKey($expense->getKey())->firstOrFail();
        $expense->delete();

        return response()->json(['message' => 'Expense deleted successfully.']);
    }

    public function receipt(Expense $expense): BinaryFileResponse
    {
        $request = request();
        $this->authorizeExpenses($request);
        $expense = $this->scopeBranch(Expense::query(), $request)->whereKey($expense->getKey())->firstOrFail();

        $path = null;
        foreach (['receipt_image', 'receipt_path', 'attachment', 'file_path'] as $column) {
            if ($expense->{$column}) {
                $path = $expense->{$column};
                break;
            }
        }
        abort_unless($path, 404);

        // Legacy public receipts must be copied to private storage before this handler
        // can serve them. Never fall back to the public disk here.
        if (str_starts_with($path, 'http')) {
            $path = parse_url($path, PHP_URL_PATH) ?: '';
            $path = preg_replace('#^/storage/#', '', $path);
        }
        $path = ltrim((string) $path, '/');
        abort_unless(str_starts_with($path, 'expense-receipts/') && !str_contains($path, '..'), 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return response()->file($disk->path($path), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function validateExpense(Request $request): array
    {
        $data = $request->validate([
            // Optional: a blank title becomes "Category - payee" or "Category - date".
            'title' => ['nullable', 'string', 'max:255'],
            'expense_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0'],
            'description' => ['nullable', 'string', 'max:2000'],
            'payee' => ['nullable', 'string', 'max:255'],
            'vendor' => ['nullable', 'string', 'max:255'],
            'reference_no' => ['nullable', 'string', 'max:255'],
            'receipt_no' => ['nullable', 'string', 'max:255'],
            // The app offers SalePaymentService::METHODS; older app versions send free text.
            'payment_method' => ['nullable', 'string', 'max:100'],
            'category' => ['required_without:category_new', 'nullable', 'string', 'max:150'],
            // A category typed in the app; it is added to the list for next time.
            'category_new' => ['nullable', 'string', 'max:150'],
            'category_id' => ['nullable', 'integer', Rule::exists('expense_categories', 'id')],
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')],
            // Admins may create expenses across branches and must choose where
            // the expense belongs; other staff are assigned their own branch.
            'branch_id' => [$request->user()->role === 'admin' ? 'required' : 'nullable', 'integer', Rule::exists('branches', 'id')],
            'receipt_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ]);
        $data['category'] = Expense::resolveCategory($data['category'] ?? null, $data['category_new'] ?? null);
        unset($data['category_new']);
        if (blank($data['title'] ?? null)) {
            $data['title'] = Expense::defaultTitle($data);
        }

        $user = $request->user();
        if ($user->role !== 'admin') {
            abort_unless($user->branch_id, 403);
            foreach (['category_id' => 'expense_categories', 'supplier_id' => 'suppliers'] as $field => $table) {
                if (!empty($data[$field]) && Schema::hasTable($table) && Schema::hasColumn($table, 'branch_id')) {
                    abort_unless(DB::table($table)->where('id', $data[$field])->where('branch_id', $user->branch_id)->exists(), 422);
                }
            }
        }
        return $data;
    }

    private function authorizeExpenses(Request $request): void
    {
        $user = $request->user();
        abort_unless($user, 401);
        // Same rule as the website: any staff role granted manage_expenses.
        abort_if($user->role === 'customer', 403);
        if ($user->role !== 'admin') {
            abort_unless(RolePermission::where('role', $user->role)->where('permission_key', 'manage_expenses')->exists(), 403);
        }
    }

    private function scopeBranch($query, Request $request)
    {
        $user = $request->user();
        if ($user->role === 'admin') return $query;
        abort_unless(Schema::hasColumn('expenses', 'branch_id') && Schema::hasTable('branches') && Schema::hasColumn('branches', 'id'), 403);
        abort_unless($user->branch_id, 403);
        return $query->where('branch_id', $user->branch_id);
    }

    private function enforceExpenseBranch(array &$data, Request $request): void
    {
        $user = $request->user();
        if ($user->role === 'admin') return;

        abort_unless(Schema::hasColumn('expenses', 'branch_id') && Schema::hasTable('branches') && Schema::hasColumn('branches', 'id'), 403);
        abort_unless($user->branch_id, 403);
        if (array_key_exists('branch_id', $data) && $data['branch_id'] !== null) {
            abort_unless((int) $data['branch_id'] === (int) $user->branch_id, 403);
        }
        $data['branch_id'] = $user->branch_id;
    }

    private function filterColumns(array $data): array
    {
        $columns = Schema::getColumnListing('expenses');

        return collect($data)
            ->except('receipt_image')
            ->filter(fn ($value, $key) => in_array($key, $columns, true))
            ->all();
    }

    private function payload(Expense $expense): array
    {
        $data = array_intersect_key($expense->toArray(), array_flip([
            'id', 'title', 'amount', 'payment_method', 'expense_date', 'category', 'description', 'branch_id', 'created_at', 'updated_at',
        ]));

        foreach (['receipt_image', 'receipt_path', 'attachment', 'file_path'] as $column) {
            $path = $expense->{$column} ?? null;

            if ($path) {
                $data['receipt_url'] = url('/api/mobile/expenses/'.$expense->getKey().'/receipt');
                break;
            }
        }

        return $data;
    }
}
