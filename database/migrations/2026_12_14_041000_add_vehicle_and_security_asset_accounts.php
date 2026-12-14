<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Akun & kategori aset untuk Area GA: Kendaraan dan Peralatan Keamanan (CCTV).
 * Hanya menambah bila belum ada — tidak menimpa akun/kategori yang sudah diubah pengguna.
 */
return new class extends Migration
{
    private array $accounts = [
        ['12300', 'Kendaraan', 'aset', 'ASET TETAP', 'D', 'Mobil / motor operasional'],
        ['12310', 'Akumulasi Penyusutan Kendaraan', 'aset', 'ASET TETAP', 'K', 'Akun pengurang (kontra aset)'],
        ['67100', 'Beban Penyusutan Kendaraan', 'beban', 'BEBAN TIDAK LANGSUNG', 'D', null],
    ];

    private array $categories = [
        ['Kendaraan', '12300', '12310', '67100', 96],
        ['Peralatan Keamanan (CCTV)', '12100', '12110', '67000', 48],
    ];

    public function up(): void
    {
        if (! DB::table('accounts')->exists()) {
            return; // database kosong: seeder yang mengisi
        }
        $now = now();
        foreach ($this->accounts as [$code, $name, $type, $group, $normal, $desc]) {
            if (! DB::table('accounts')->where('code', $code)->exists()) {
                DB::table('accounts')->insert([
                    'code' => $code, 'name' => $name, 'type' => $type, 'group' => $group, 'normal_balance' => $normal,
                    'is_cash' => false, 'description' => $desc, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
        $id = fn ($code) => DB::table('accounts')->where('code', $code)->value('id');
        foreach ($this->categories as [$name, $asset, $accum, $expense, $life]) {
            if (! DB::table('asset_categories')->where('name', $name)->exists()) {
                DB::table('asset_categories')->insert([
                    'name' => $name, 'asset_account_id' => $id($asset), 'accumulated_account_id' => $id($accum),
                    'expense_account_id' => $id($expense), 'default_life_months' => $life, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        $catNames = array_column($this->categories, 0);
        $used = DB::table('assets')->join('asset_categories', 'asset_categories.id', '=', 'assets.asset_category_id')
            ->whereIn('asset_categories.name', $catNames)->exists();
        if ($used) {
            throw new RuntimeException('Kategori Kendaraan/Peralatan Keamanan sudah dipakai aset; tidak bisa di-rollback.');
        }
        DB::table('asset_categories')->whereIn('name', $catNames)->delete();
        $codes = ['12300', '12310', '67100'];
        if (! DB::table('journal_lines')->whereIn('account_id', DB::table('accounts')->whereIn('code', $codes)->pluck('id'))->exists()) {
            DB::table('accounts')->whereIn('code', $codes)->delete();
        }
    }
};
