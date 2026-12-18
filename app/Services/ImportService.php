<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\EquipmentType;
use App\Models\Investor;
use App\Models\RentalUnit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Impor data dari file "Omah Visual Pembukuan" (Google Sheets -> unduh .xlsx).
 * Aset yang dibeli sebelum tanggal mulai ERP masuk sebagai saldo awal (tanpa jurnal pembelian),
 * akumulasi penyusutannya dihitung ulang dengan aturan ERP. Aset yang dibeli setelahnya dibuatkan jurnal pembelian.
 */
class ImportService
{
    private const BANK_MAP = ['rekening bca' => '11200', 'kas tunai' => '11100', 'rekening mandiri' => '11210'];

    private const UNIT_STATUS = ['normal' => 'tersedia', 'sehat' => 'tersedia', 'rusak' => 'rusak', 'maintanance' => 'maintenance', 'maintenance' => 'maintenance', 'hilang' => 'hilang'];

    /** Awalan kode unit otomatis per kelompok alat (kolom JENIS ALAT di Inventory Rental). */
    private const CODE_PREFIX = [
        'KAMERA' => 'KAM', 'LENSA' => 'LNS', 'LIVECAM EQUIPMENT' => 'LCE', 'LIGHTING EQUIPMENT' => 'LGT', 'LIGHTING' => 'LGT',
        'HANDPHONE' => 'HP', 'BATERAI' => 'BAT', 'TRIPOD' => 'TRP', 'TV' => 'TV', 'KAMERA EQUIPMENT' => 'KME',
        'GIMBAL EQUIPMENT' => 'GMB', 'AUDIO' => 'AUD', 'ACTION CAMERA' => 'ACT', 'LCD PROYEKTOR' => 'PRJ', 'DRONE' => 'DRN',
        'LCD MONITOR' => 'MON', 'MEMORY' => 'MEM',
    ];

    private const CONDITION = ['normal' => 'baik', 'baik' => 'baik', 'rusak' => 'rusak', 'maintanance' => 'maintenance', 'maintenance' => 'maintenance'];

    public array $log = [];

    public function __construct(private AssetService $assets) {}

    public function importWorkbook(string $path, Carbon $cutover): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $reader->setLoadSheetsOnly(['Aset Omah Visual', 'Aset Rental Omah Visual', 'Inventory Rental']);
        $book = $reader->load($path);

        DB::transaction(function () use ($book, $cutover) {
            if ($ws = $book->getSheetByName('Aset Omah Visual')) {
                $this->importAssets($ws, $cutover, office: true);
            }
            if ($ws = $book->getSheetByName('Aset Rental Omah Visual')) {
                $this->importAssets($ws, $cutover, office: false);
            }
            if ($ws = $book->getSheetByName('Inventory Rental')) {
                $this->importUnits($ws);
            }
        });

        return $this->log;
    }

    private function cell(Worksheet $ws, string $col, int $row): mixed
    {
        $c = $ws->getCell($col.$row);
        $v = $c->getValue();
        if (is_string($v) && str_starts_with($v, '=')) {
            $v = $c->getOldCalculatedValue();
        }

        return is_string($v) ? trim($v) : $v;
    }

    private function date(mixed $v): ?Carbon
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_numeric($v)) {
            return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $v));
        }
        try {
            return Carbon::parse($v);
        } catch (\Throwable) {
            return null;
        }
    }

    private function brandId(?string $name): ?int
    {
        if (! $name) {
            return null;
        }
        $brand = Brand::whereRaw('LOWER(name) = ?', [Str::lower($name)])->first() ?? Brand::create(['name' => Str::title($name)]);

        return $brand->id;
    }

    private function typeId(?string $name): ?int
    {
        if (! $name) {
            return null;
        }
        $aliases = ['kamera mirroles' => 'Kamera Mirrorless', 'acc' => 'Aksesoris', 'hp' => 'Handphone', 'kamera' => 'Camcorder'];
        $name = $aliases[Str::lower($name)] ?? Str::title(Str::lower($name));
        $type = EquipmentType::whereRaw('LOWER(name) = ?', [Str::lower($name)])->first() ?? EquipmentType::create(['name' => $name]);

        return $type->id;
    }

    private function importAssets(Worksheet $ws, Carbon $cutover, bool $office): void
    {
        // Kolom berbeda antara sheet aset kantor dan aset rental
        $map = $office
            ? ['date' => 'B', 'code' => 'C', 'type' => 'D', 'cat' => 'E', 'bank' => 'F', 'name' => 'G', 'note' => 'H', 'qty' => 'J', 'price' => 'K', 'residual' => 'M', 'life' => 'N', 'cond' => 'S']
            : ['date' => 'B', 'code' => 'C', 'type' => 'D', 'cat' => 'E', 'bank' => 'F', 'brand' => 'G', 'eqtype' => 'H', 'serial' => 'I', 'name' => 'J', 'complete' => 'K', 'note' => 'L', 'qty' => 'M', 'price' => 'N', 'residual' => 'P', 'life' => 'Q', 'cond' => 'AI', 'remark' => 'AJ'];

        $openingDate = $cutover->copy()->subDay();
        $created = 0;
        $zeroPrice = 0;
        $noDate = 0;
        $last = $ws->getHighestDataRow();
        for ($r = 11; $r <= $last; $r++) {
            $name = $this->cell($ws, $map['name'], $r);
            if (! $name) {
                continue;
            }
            $price = $this->cell($ws, $map['price'], $r);
            $date = $this->date($this->cell($ws, $map['date'], $r));
            $flags = [];
            if (! is_numeric($price)) {
                $price = 0; // dicatat sebagai inventaris Rp0, harga dilengkapi nanti
                $flags[] = 'Harga belum diisi (impor Rp0)';
                $zeroPrice++;
            }
            if (! $date) {
                $date = $openingDate->copy(); // tanggal beli tidak diketahui -> diperlakukan sebagai aset saldo awal
                $flags[] = 'Tanggal beli tidak diketahui (dicatat per '.$openingDate->format('d/m/Y').')';
                $noDate++;
            }
            $catName = $this->cell($ws, $map['cat'], $r) ?: ($office ? 'Perlengkapan Kantor' : 'Alat Rental');
            $category = AssetCategory::whereRaw('LOWER(name) = ?', [Str::lower(trim($catName))])->first()
                ?? AssetCategory::where('name', $office ? 'Perlengkapan Kantor' : 'Alat Rental')->first();
            $depreciable = Str::lower((string) $this->cell($ws, $map['type'], $r)) === 'aset penyusutan';
            $life = (int) ($this->cell($ws, $map['life'], $r) ?: 0) ?: null;
            $bank = self::BANK_MAP[Str::lower((string) $this->cell($ws, $map['bank'], $r))] ?? '11200';
            $qty = max(1, (int) ($this->cell($ws, $map['qty'], $r) ?: 1));
            $code = $this->cell($ws, $map['code'], $r) ?: null;
            if ($code && Asset::where('code', $code)->exists()) {
                $code = null;
            }
            $condRaw = Str::lower((string) $this->cell($ws, $map['cond'], $r));

            $data = [
                'code' => $code,
                'name' => $name,
                'purchase_date' => $date,
                'asset_category_id' => $category->id,
                'brand_id' => isset($map['brand']) ? $this->brandId($this->cell($ws, $map['brand'], $r)) : null,
                'equipment_type_id' => isset($map['eqtype']) ? $this->typeId($this->cell($ws, $map['eqtype'], $r)) : null,
                'serial_number' => isset($map['serial']) ? ($this->cell($ws, $map['serial'], $r) ?: null) : null,
                'completeness' => isset($map['complete']) ? ($this->cell($ws, $map['complete'], $r) ?: null) : null,
                'acquisition_note' => Str::lower((string) $this->cell($ws, $map['note'], $r)) ?: null,
                'is_depreciable' => $depreciable && $life,
                'quantity' => $qty,
                'unit_price' => (float) $price,
                'residual_value' => (float) ($this->cell($ws, $map['residual'], $r) ?: 0),
                'useful_life_months' => $life,
                'payment_account_id' => Account::where('code', $bank)->value('id'),
                'condition' => self::CONDITION[$condRaw] ?? 'baik',
                'notes' => implode('. ', array_filter([
                    isset($map['remark']) && is_string($this->cell($ws, $map['remark'], $r)) && ! str_starts_with($this->cell($ws, $map['remark'], $r), '#') ? $this->cell($ws, $map['remark'], $r) : null,
                    ...$flags,
                ])) ?: null,
            ];

            if ($date->lt($cutover)) {
                $data['cost'] = $qty * (float) $price;
                $asset = new Asset($data);
                $data['opening_date'] = $openingDate;
                $data['opening_accumulated'] = $asset->scheduledAccumulated($openingDate->year, $openingDate->month);
                Asset::create($data);
            } else {
                $this->assets->purchase($data);
            }
            $created++;
        }
        $this->log[] = ($office ? 'Aset kantor' : 'Aset rental').": $created diimpor"
            .($zeroPrice ? ", $zeroPrice tanpa harga (Rp0)" : '').($noDate ? ", $noDate tanpa tanggal beli" : '').'.';
    }

    private function importUnits(Worksheet $ws): void
    {
        $created = 0;
        $investors = [];
        $last = $ws->getHighestDataRow();
        for ($r = 6; $r <= $last; $r++) {
            $name = $this->cell($ws, 'I', $r);
            $code = $this->cell($ws, 'H', $r);
            if (! $name || Str::upper($name) === 'NAMA UNIT' || Str::upper((string) $code) === 'KODE BARANG') {
                continue;
            }
            // Baris biaya layanan (bukan alat) di daftar harga
            if (Str::contains(Str::lower($name), 'pendaftaran member')) {
                $this->log[] = "Baris \"$name\" dilewati (biaya layanan, bukan alat).";

                continue;
            }
            // Kepemilikan: INVESTOR -> investor sementara (lengkapi di menu Investor), MVP -> mitra bernama MVP
            $ownerName = match (Str::upper(trim((string) $this->cell($ws, 'G', $r)))) {
                'INVESTOR' => 'Investor (lengkapi data)',
                'MVP' => 'MVP',
                default => null,
            };
            $investorId = null;
            if ($ownerName) {
                $investors[$ownerName] ??= Investor::firstOrCreate(['name' => $ownerName], ['share_percent' => 50])->id;
                $investorId = $investors[$ownerName];
            }
            $num = fn ($v) => is_numeric($v) ? (float) $v : null;
            $code = $code ? trim((string) $code) : null;
            if ($code && RentalUnit::where('code', $code)->exists()) {
                $code = $code.'-'.$r;
            }
            $group = Str::upper(trim((string) $this->cell($ws, 'C', $r)));
            $isLens = Str::contains(Str::lower((string) $this->cell($ws, 'E', $r).' '.$name), ['lensa', 'lens', 'mm f']);
            $code ??= $this->nextUnitCode(self::CODE_PREFIX[$group] ?? ($isLens ? 'LNS' : 'UNT'));
            RentalUnit::create([
                'code' => $code,
                'name' => $name,
                'global_name' => $this->cell($ws, 'J', $r) ?: null,
                'group_name' => $group ?: null,
                'equipment_type_id' => $this->typeId($this->cell($ws, 'E', $r)),
                'brand_id' => $this->brandId($this->cell($ws, 'F', $r)),
                'completeness' => $this->cell($ws, 'K', $r) ?: null,
                'position' => $this->cell($ws, 'L', $r) ?: null,
                'notes' => $this->cell($ws, 'M', $r) ?: null,
                'status' => self::UNIT_STATUS[Str::lower((string) $this->cell($ws, 'N', $r))] ?? 'tersedia',
                'price_24h' => $num($this->cell($ws, 'O', $r)) ?? 0,
                'price_12h' => $num($this->cell($ws, 'P', $r)),
                'price_6h' => $num($this->cell($ws, 'Q', $r)),
                'price_member' => $num($this->cell($ws, 'R', $r)),
                'owner_type' => $investorId ? 'investor' : 'omah_visual',
                'investor_id' => $investorId,
            ]);
            $created++;
        }
        $this->log[] = "Unit rental: $created diimpor.".($investors ? ' Unit milik investor/mitra ditautkan ke: '.implode(', ', array_keys($investors)).' — lengkapi datanya di menu Investor.' : '');
    }

    /** Kode berurutan per awalan, misalnya KAM-001, yang belum dipakai unit lain. */
    private function nextUnitCode(string $prefix): string
    {
        $n = RentalUnit::where('code', 'like', $prefix.'-%')->pluck('code')
            ->map(fn (string $code) => (int) Str::after($code, $prefix.'-'))->max() ?? 0;

        return sprintf('%s-%03d', $prefix, $n + 1);
    }

    /**
     * Impor customer dari CSV (ekspor sheet DATA CUSTOMER di KASIR 1).
     * Header dikenali otomatis: nama, telp/hp/wa, nik/ktp, instagram/ig, alamat, kategori/status.
     */
    public function importCustomers(string $path): array
    {
        $fh = fopen($path, 'r');
        $first = fgets($fh);
        $delim = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        rewind($fh);

        // cari baris header (baris pertama yang mengandung "nama")
        $header = null;
        while (($row = fgetcsv($fh, 0, $delim)) !== false) {
            $lower = array_map(fn ($h) => Str::lower(trim((string) $h)), $row);
            if (collect($lower)->contains(fn ($h) => str_contains($h, 'nama'))) {
                $header = $lower;
                break;
            }
        }
        if (! $header) {
            return ['Header tidak ditemukan. Pastikan ada kolom "Nama".'];
        }
        $find = fn (array $keys) => collect($header)->search(fn ($h) => collect($keys)->contains(fn ($k) => str_contains($h, $k)));
        $idx = [
            'name' => $find(['nama']),
            'phone' => $find(['telp', 'hp', 'wa', 'phone', 'whatsapp']),
            'id_number' => $find(['nik', 'ktp', 'identitas']),
            'instagram' => $find(['instagram', 'ig']),
            'address' => $find(['alamat']),
            'segment' => $find(['kategori', 'status', 'pekerjaan']),
        ];

        $created = 0;
        $updated = 0;
        while (($row = fgetcsv($fh, 0, $delim)) !== false) {
            $get = fn ($k) => $idx[$k] !== false ? trim((string) ($row[$idx[$k]] ?? '')) : '';
            $name = $get('name');
            if ($name === '') {
                continue;
            }
            $phone = preg_replace('/\D+/', '', $get('phone')) ?: null;
            if ($phone && str_starts_with($phone, '62')) {
                $phone = '0'.substr($phone, 2);
            }
            $seg = Str::lower($get('segment'));
            $segment = collect(['mahasiswa', 'pelajar', 'pekerja'])->first(fn ($s) => str_contains($seg, $s)) ?? null;
            $attrs = array_filter([
                'name' => Str::title($name), 'id_number' => $get('id_number') ?: null, 'instagram' => $get('instagram') ?: null,
                'address' => $get('address') ?: null, 'segment' => $segment,
            ]);
            $existing = $phone ? Customer::where('phone', $phone)->first() : null;
            if ($existing) {
                $existing->update($attrs);
                $updated++;
            } else {
                Customer::create($attrs + ['phone' => $phone]);
                $created++;
            }
        }
        fclose($fh);

        return ["Customer: $created baru, $updated diperbarui."];
    }
}
