<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ChartOfAccount;
use App\Models\MasterCostItem;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class MasterCostItemController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:finance.view|accounting.view|crm.view|setting.view|setting.manage', only: ['index']),
            new Middleware('permission:finance.view|accounting.view|crm.view|traffic.view|do.view|setting.view|setting.manage', only: ['lookup']),
            new Middleware('permission:cost_item.manage|finance.manage|accounting.manage|setting.manage', except: ['index', 'lookup']),
        ];
    }

    public function index(Request $request)
    {
        $query = MasterCostItem::with('account');

        if ($request->filled('category')) {
            $query->where('category', strtoupper(trim((string) $request->category)));
        }
        if ($request->filled('search')) {
            $s = trim((string) $request->search);
            $query->where(function ($q) use ($s) {
                $q->where('code', 'like', "%{$s}%")
                    ->orWhere('name', 'like', "%{$s}%");
            });
        }

        $items = $query->orderBy('category')->orderBy('code')->paginate(25)->withQueryString();
        $coaAccounts = ChartOfAccount::where('is_active', true)->orderBy('code')->get(['id', 'code', 'name', 'type']);
        $categories = MasterCostItem::CATEGORIES;

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'data' => $items]);
        }

        return view('finance.cost_items_index', compact('items', 'coaAccounts', 'categories'));
    }

    public function lookup(Request $request)
    {
        $query = MasterCostItem::with('account:id,code,name')
            ->where('is_active', true);

        if ($request->filled('category')) {
            $query->where('category', strtoupper(trim((string) $request->category)));
        }
        if ($request->filled('q')) {
            $s = trim((string) $request->q);
            $query->where(function ($sub) use ($s) {
                $sub->where('code', 'like', "%{$s}%")
                    ->orWhere('name', 'like', "%{$s}%");
            });
        }

        return response()->json([
            'status' => 'success',
            'data' => $query->orderBy('name')->limit(50)->get(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:40|unique:master_cost_items,code',
            'name' => 'required|string|max:180',
            'category' => 'required|string|max:50',
            'account_id' => 'nullable|uuid|exists:chart_of_accounts,id',
            'default_unit' => 'required|string|max:30',
            'default_price_idr' => 'required|numeric|min:0',
            'is_taxable_ppn' => 'nullable|boolean',
            'is_reimbursable' => 'nullable|boolean',
            'description' => 'nullable|string',
        ]);

        $item = MasterCostItem::create([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'category' => strtoupper(trim($validated['category'])),
            'account_id' => $validated['account_id'] ?? null,
            'default_unit' => strtoupper(trim($validated['default_unit'])),
            'default_price_idr' => (float) $validated['default_price_idr'],
            'is_taxable_ppn' => (bool) ($validated['is_taxable_ppn'] ?? true),
            'is_reimbursable' => (bool) ($validated['is_reimbursable'] ?? false),
            'is_active' => true,
            'description' => $validated['description'] ?? null,
        ]);

        AuditLog::record('CREATE_COST_ITEM', 'MasterCostItem', $item->id, null, ['code' => $item->code, 'name' => $item->name]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'data' => $item]);
        }

        return back()->with('success', "Komponen biaya [{$item->code}] berhasil ditambahkan.");
    }

    public function update(Request $request, string $id)
    {
        $item = MasterCostItem::findOrFail($id);
        $validated = $request->validate([
            'code' => 'required|string|max:40|unique:master_cost_items,code,' . $item->id,
            'name' => 'required|string|max:180',
            'category' => 'required|string|max:50',
            'account_id' => 'nullable|uuid|exists:chart_of_accounts,id',
            'default_unit' => 'required|string|max:30',
            'default_price_idr' => 'required|numeric|min:0',
            'is_taxable_ppn' => 'nullable|boolean',
            'is_reimbursable' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'description' => 'nullable|string',
        ]);

        $old = $item->only(['code', 'name', 'default_price_idr', 'account_id']);
        $item->update([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'category' => strtoupper(trim($validated['category'])),
            'account_id' => $validated['account_id'] ?? null,
            'default_unit' => strtoupper(trim($validated['default_unit'])),
            'default_price_idr' => (float) $validated['default_price_idr'],
            'is_taxable_ppn' => (bool) ($validated['is_taxable_ppn'] ?? false),
            'is_reimbursable' => (bool) ($validated['is_reimbursable'] ?? false),
            'is_active' => (bool) ($validated['is_active'] ?? $item->is_active),
            'description' => $validated['description'] ?? null,
        ]);

        AuditLog::record('UPDATE_COST_ITEM', 'MasterCostItem', $item->id, $old, $item->only(['code', 'name', 'default_price_idr', 'account_id']));

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'data' => $item->fresh()]);
        }

        return back()->with('success', "Komponen biaya [{$item->code}] berhasil diperbarui.");
    }

    public function toggle(string $id)
    {
        $item = MasterCostItem::findOrFail($id);
        $item->update(['is_active' => !$item->is_active]);

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['status' => 'success', 'is_active' => $item->is_active]);
        }

        return back()->with('success', "Status komponen biaya [{$item->code}] diperbarui.");
    }

    public function destroy(string $id)
    {
        $item = MasterCostItem::findOrFail($id);
        $item->delete();
        AuditLog::record('SOFT_DELETE_COST_ITEM', 'MasterCostItem', $item->id, ['code' => $item->code], ['status' => 'SOFT_DELETED']);

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['status' => 'success', 'message' => 'Komponen biaya dipindahkan ke Recycle Bin.']);
        }

        return back()->with('success', "Komponen biaya [{$item->code}] dipindahkan ke Recycle Bin.");
    }
}
