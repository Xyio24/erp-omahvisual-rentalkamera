<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\AssetCategory;
use App\Models\Brand;
use App\Models\EquipmentType;
use Illuminate\Database\Seeder;

class MasterDataSeeder extends Seeder
{
    public function run(): void
    {
        $acc = fn (string $code) => Account::where('code', $code)->value('id');

        // Kategori aset dari sheet "periode" -> akun aset, akumulasi, beban penyusutan
        $categories = [
            ['Alat Rental', '12200', '12210', '51000', 24],
            ['Alat Komputer', '12100', '12110', '67000', 36],
            ['Perlengkapan Kantor', '12100', '12110', '67000', 48],
            ['Alat Pembersihan', '12100', '12110', '67000', 24],
            ['Tools Kit Perbaikan', '12100', '12110', '67000', 36],
            ['Kendaraan', '12300', '12310', '67100', 96],
            ['Peralatan Keamanan (CCTV)', '12100', '12110', '67000', 48],
        ];
        foreach ($categories as [$name, $asset, $accum, $expense, $life]) {
            AssetCategory::updateOrCreate(['name' => $name], [
                'asset_account_id' => $acc($asset), 'accumulated_account_id' => $acc($accum),
                'expense_account_id' => $acc($expense), 'default_life_months' => $life,
            ]);
        }

        $brands = ['Canon', 'Sony', 'Nikon', 'Zhiyun', 'Hollyland', 'GoPro', 'Sigma', 'DJI', 'Godox', 'Feelworld', 'Tascam',
            'Saramonic', 'BenQ', 'Yongnuo', 'Epson', 'Boya', 'Rode', 'Yunteng', 'Kingjoy', 'Lexar', 'Apple', 'Unitek',
            'Insta360', 'Benro', 'Samsung', 'Sharp', 'InFocus', 'Accsoon', 'Blackmagic', 'Ezcap', 'Asus', 'Bafo', 'Fujifilm',
            'Huawei', 'Dat28 Pro', 'My Screen', 'No Brand'];
        foreach ($brands as $b) {
            Brand::firstOrCreate(['name' => $b]);
        }

        $types = ['Kamera DSLR', 'Kamera Mirrorless', 'Camcorder', 'Action Cam', 'Lighting', 'Audio', 'Aksesoris', 'Stabilizer',
            'Lensa', 'Monitor', 'Handphone', 'Drone', 'Livecam', 'TV', 'Tripod', 'Lightstand', 'Proyektor', 'Capture Card',
            'Laptop', 'Kabel', 'Baterai', 'Memory', 'Modem'];
        foreach ($types as $t) {
            EquipmentType::firstOrCreate(['name' => $t]);
        }
    }
}
