<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\AssetCategory;
use App\Models\Brand;
use App\Models\EquipmentType;
use Illuminate\Http\Request;

class MasterController extends Controller
{
    public function index()
    {
        return view('master.index', [
            'title' => 'Data Master',
            'brands' => Brand::orderBy('name')->get(), 'types' => EquipmentType::orderBy('name')->get(),
            'categories' => AssetCategory::with(['assetAccount', 'accumulatedAccount', 'expenseAccount'])->orderBy('name')->get(),
            'accounts' => Account::orderBy('code')->get(),
        ]);
    }

    public function store(Request $request, string $type)
    {
        $name = $request->validate(['name' => 'required|string|max:255'])['name'];
        match ($type) {
            'brand' => Brand::firstOrCreate(['name' => $name]),
            'type' => EquipmentType::firstOrCreate(['name' => $name]),
            'category' => AssetCategory::create($request->validate([
                'name' => 'required|unique:asset_categories,name', 'asset_account_id' => 'required|exists:accounts,id',
                'accumulated_account_id' => 'required|exists:accounts,id', 'expense_account_id' => 'required|exists:accounts,id',
                'default_life_months' => 'nullable|integer|min:1',
            ])),
            default => abort(404),
        };

        return back()->with('success', 'Data ditambahkan.');
    }

    public function updateCategory(Request $request, AssetCategory $category)
    {
        $category->update($request->validate([
            'asset_account_id' => 'required|exists:accounts,id', 'accumulated_account_id' => 'required|exists:accounts,id',
            'expense_account_id' => 'required|exists:accounts,id', 'default_life_months' => 'nullable|integer|min:1',
        ]));

        return back()->with('success', 'Kategori diperbarui.');
    }
}
