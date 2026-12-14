<?php

namespace Database\Seeders;

use App\Models\Account;
use Illuminate\Database\Seeder;

class AccountSeeder extends Seeder
{
    public function run(): void
    {
        // [kode, nama, type, group, saldo normal, kas/bank?, keterangan / kode lama]
        $accounts = [
            ['11100', 'Kas Tunai', 'aset', 'ASET LANCAR', 'D', true, 'Kode lama 11300'],
            ['11200', 'Bank BCA', 'aset', 'ASET LANCAR', 'D', true, 'Kode lama 11100 Rekening BCA'],
            ['11210', 'Bank Mandiri', 'aset', 'ASET LANCAR', 'D', true, 'Kode lama 11200'],
            ['11220', 'QRIS (Saldo Settlement)', 'aset', 'ASET LANCAR', 'D', true, 'Dana QRIS yang belum masuk rekening'],
            ['11300', 'Kas Maintenance', 'aset', 'ASET LANCAR', 'D', true, 'Dana cadangan maintenance (kode lama 11500)'],
            ['11310', 'Kas Penyusutan', 'aset', 'ASET LANCAR', 'D', true, 'Dana cadangan pengadaan (kode lama 11600)'],
            ['11320', 'Kas Promosi', 'aset', 'ASET LANCAR', 'D', true, 'Kode lama 12300'],
            ['11330', 'Kas Sewa Tempat', 'aset', 'ASET LANCAR', 'D', true, 'Kode lama 11310'],
            ['11400', 'Piutang Usaha', 'aset', 'ASET LANCAR', 'D', false, 'Tagihan sewa pelanggan yang belum lunas'],
            ['11410', 'Piutang Lain-lain', 'aset', 'ASET LANCAR', 'D', false, 'Kode lama 11400 Piutang'],
            ['11420', 'Piutang Karyawan (Kasbon)', 'aset', 'ASET LANCAR', 'D', false, 'Kasbon karyawan, dipotong saat gajian'],
            ['11500', 'Sewa Dibayar Dimuka', 'aset', 'ASET LANCAR', 'D', false, 'Kode lama 12400'],
            ['11510', 'Bandwidth Dibayar Dimuka', 'aset', 'ASET LANCAR', 'D', false, 'Kode lama 12500'],
            ['11600', 'Persediaan Aksesoris & Perlengkapan', 'aset', 'ASET LANCAR', 'D', false, 'Baterai, memory, kabel habis pakai'],
            ['12100', 'Peralatan Kantor', 'aset', 'ASET TETAP', 'D', false, 'Kode lama 12100 Aset Tetap'],
            ['12110', 'Akumulasi Penyusutan Peralatan Kantor', 'aset', 'ASET TETAP', 'K', false, 'Akun pengurang (kontra aset)'],
            ['12200', 'Peralatan Rental', 'aset', 'ASET TETAP', 'D', false, 'Kode lama 12200 Aset Penyusutan'],
            ['12210', 'Akumulasi Penyusutan Peralatan Rental', 'aset', 'ASET TETAP', 'K', false, 'Akun pengurang (kontra aset)'],
            ['12300', 'Kendaraan', 'aset', 'ASET TETAP', 'D', false, 'Mobil / motor operasional'],
            ['12310', 'Akumulasi Penyusutan Kendaraan', 'aset', 'ASET TETAP', 'K', false, 'Akun pengurang (kontra aset)'],
            ['21100', 'Hutang Usaha', 'kewajiban', 'KEWAJIBAN', 'K', false, 'Kode lama 21000 Hutang Jangka Pendek'],
            ['21200', 'Uang Muka / DP Pelanggan', 'kewajiban', 'KEWAJIBAN', 'K', false, 'DP booking sebelum alat diambil'],
            ['21300', 'Hutang Gaji', 'kewajiban', 'KEWAJIBAN', 'K', false, null],
            ['21400', 'Hutang Bagi Hasil Investor', 'kewajiban', 'KEWAJIBAN', 'K', false, null],
            ['21500', 'Hutang Modem', 'kewajiban', 'KEWAJIBAN', 'K', false, 'Kode lama 23000'],
            ['22100', 'Hutang Jangka Panjang', 'kewajiban', 'KEWAJIBAN', 'K', false, 'Kode lama 22000'],
            ['31000', 'Modal Disetor', 'ekuitas', 'EKUITAS', 'K', false, null],
            ['32000', 'Laba Ditahan', 'ekuitas', 'EKUITAS', 'K', false, null],
            ['32100', 'Laba Ditahan - Dana Penyusutan', 'ekuitas', 'EKUITAS', 'K', false, 'Kode lama 34000'],
            ['32200', 'Laba Ditahan - Dana Sewa Tempat', 'ekuitas', 'EKUITAS', 'K', false, 'Kode lama 35000'],
            ['32300', 'Laba Ditahan - Dana Maintenance', 'ekuitas', 'EKUITAS', 'K', false, 'Kode lama 36000'],
            ['33000', 'Laba (Rugi) Tahun Berjalan', 'ekuitas', 'EKUITAS', 'K', false, 'Dihitung otomatis dari Laba Rugi'],
            ['34000', 'Prive / Pengambilan Pemilik', 'ekuitas', 'EKUITAS', 'D', false, null],
            ['41000', 'Pendapatan Sewa', 'pendapatan', 'PENDAPATAN', 'K', false, 'Kode lama 4-1000'],
            ['41100', 'Diskon Sewa', 'pendapatan', 'PENDAPATAN', 'D', false, 'Pengurang pendapatan'],
            ['42000', 'Pendapatan Denda', 'pendapatan', 'PENDAPATAN', 'K', false, 'Denda keterlambatan & kerusakan'],
            ['43000', 'Pendapatan Lain-lain', 'pendapatan', 'PENDAPATAN', 'K', false, 'Kode lama 4-3000'],
            ['51000', 'Beban Penyusutan Peralatan Rental', 'beban', 'BEBAN LANGSUNG', 'D', false, 'Kode lama 5-1000'],
            ['52000', 'Beban Perlengkapan Rental', 'beban', 'BEBAN LANGSUNG', 'D', false, 'Kode lama 5-2000 biaya Pembelian'],
            ['53000', 'Beban Maintenance', 'beban', 'BEBAN LANGSUNG', 'D', false, 'Kode lama 5-3000'],
            ['54000', 'Beban Iklan', 'beban', 'BEBAN LANGSUNG', 'D', false, 'Kode lama 5-4000'],
            ['55000', 'Beban Pemasaran', 'beban', 'BEBAN LANGSUNG', 'D', false, 'Kode lama 5-5000'],
            ['56000', 'Beban Bagi Hasil Investor', 'beban', 'BEBAN LANGSUNG', 'D', false, null],
            ['57000', 'Beban Kehilangan & Penghapusan Aset', 'beban', 'BEBAN LANGSUNG', 'D', false, 'Data Kerugian Perusahaan'],
            ['61000', 'Beban Gaji Karyawan', 'beban', 'BEBAN TIDAK LANGSUNG', 'D', false, 'Kode lama 6-1000'],
            ['62000', 'Beban Listrik, Internet & Telepon', 'beban', 'BEBAN TIDAK LANGSUNG', 'D', false, 'Kode lama 6-2000'],
            ['63000', 'Beban ATK & Administrasi', 'beban', 'BEBAN TIDAK LANGSUNG', 'D', false, 'Kode lama 6-3000'],
            ['64000', 'Beban Transportasi', 'beban', 'BEBAN TIDAK LANGSUNG', 'D', false, 'Kode lama 6-4000'],
            ['65000', 'Beban Konsumsi', 'beban', 'BEBAN TIDAK LANGSUNG', 'D', false, 'Kode lama 6-5000'],
            ['66000', 'Beban Sewa Tempat', 'beban', 'BEBAN TIDAK LANGSUNG', 'D', false, 'Kode lama 6-6000'],
            ['67000', 'Beban Penyusutan Peralatan Kantor', 'beban', 'BEBAN TIDAK LANGSUNG', 'D', false, null],
            ['67100', 'Beban Penyusutan Kendaraan', 'beban', 'BEBAN TIDAK LANGSUNG', 'D', false, null],
            ['68000', 'Beban Air, Kebersihan & Keamanan', 'beban', 'BEBAN TIDAK LANGSUNG', 'D', false, null],
            ['69000', 'Beban THR & Kesejahteraan Karyawan', 'beban', 'BEBAN TIDAK LANGSUNG', 'D', false, 'THR, gathering'],
            ['69100', 'Beban Sosial', 'beban', 'BEBAN TIDAK LANGSUNG', 'D', false, 'Kurban, sosial'],
            ['69200', 'Beban Administrasi Bank', 'beban', 'BEBAN TIDAK LANGSUNG', 'D', false, null],
            ['69900', 'Beban Lain-lain', 'beban', 'BEBAN TIDAK LANGSUNG', 'D', false, null],
        ];

        foreach ($accounts as [$code, $name, $type, $group, $normal, $isCash, $desc]) {
            Account::updateOrCreate(['code' => $code], [
                'name' => $name, 'type' => $type, 'group' => $group, 'normal_balance' => $normal,
                'is_cash' => $isCash, 'description' => $desc, 'is_active' => true,
            ]);
        }
    }
}
