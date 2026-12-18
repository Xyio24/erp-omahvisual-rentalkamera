<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Customer;
use App\Models\Journal;
use App\Models\Rental;
use App\Models\RentalItem;
use App\Models\RentalPayment;
use App\Models\RentalUnit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Impor spreadsheet kasir lama (sheet DATA CUSTOMER, History invoice Data Base, INVOICE BLM LNS).
 *
 * Aturan pembukuan (tanggal mulai ERP = $cutover):
 *  - Invoice dengan tanggal ambil sebelum cutover: riwayat tanpa jurnal. Sisa tagihan yang masih dipantau
 *    (ada di sheet INVOICE BLM LNS) menjadi saldo awal piutang per H-1; sisa lain dianggap tidak ditagih (masuk diskon).
 *    Pelunasan yang terjadi sejak cutover dijurnal ke kas/bank.
 *  - Invoice dengan tanggal ambil sejak cutover: dijurnal lengkap (DP, pendapatan saat diambil, pelunasan).
 *    DP yang diterima sebelum cutover menjadi saldo awal uang muka pelanggan.
 */
class KasirImportService
{
    private const PAYMENT_ACCOUNT = ['tunai' => '11100', 'bca' => '11200', 'qris' => '11200'];

    private const ITEM_COLUMNS = ['G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P'];

    private const PRICE_COLUMNS = ['AH', 'AI', 'AJ', 'AK', 'AL', 'AM', 'AN', 'AO', 'AP', 'AQ'];

    private const SOURCE_MAP = ['instagram' => 'instagram', 'rekomendasi' => 'teman', 'teman' => 'teman', 'tiktok' => 'tiktok', 'google' => 'google', 'whatsapp' => 'whatsapp', 'facebook' => 'lainnya'];

    /** @var list<string> */
    public array $log = [];

    /** @var array<string, int> no pelanggan lama => customer id */
    private array $customerByLegacy = [];

    /** @var array<string, int> nama unit (dinormalkan) => unit id */
    private array $unitByName = [];

    private int $archivedUnits = 0;

    private Carbon $cutover;

    private Carbon $openingDate;

    public function __construct(private JournalService $journals) {}

    /** @return list<string> */
    public function import(string $path, Carbon $cutover, bool $replace = false): array
    {
        $this->cutover = $cutover->copy()->startOfDay();
        $this->openingDate = $this->cutover->copy()->subDay();
        if ($replace) {
            $this->removePreviousImport();
        }
        if (Customer::exists() || Rental::exists()) {
            throw new \RuntimeException('Database sudah berisi customer atau invoice. Impor kasir hanya untuk database yang masih kosong (atau pakai --replace untuk mengganti hasil impor sebelumnya).');
        }

        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $reader->setLoadSheetsOnly(['DATA CUSTOMER', 'History invoice Data Base', 'INVOICE BLM LNS']);
        $book = $reader->load($path);

        DB::transaction(function () use ($book) {
            $this->importCustomers($book->getSheetByName('DATA CUSTOMER'));
            $tracked = $this->trackedReceivables($book->getSheetByName('INVOICE BLM LNS'));
            $this->importInvoices($book->getSheetByName('History invoice Data Base'), $tracked);
        });

        return $this->log;
    }

    /**
     * Hapus hasil impor kasir sebelumnya (preview) beserta jurnalnya. Ditolak bila sudah ada invoice
     * yang dibuat langsung di ERP atau customer yang sudah punya akun member.
     */
    private function removePreviousImport(): void
    {
        $native = Rental::where(fn ($q) => $q->whereNull('notes')->orWhere('notes', 'not like', 'Impor kasir lama%'))->count();
        if ($native > 0) {
            throw new \RuntimeException("Ada $native invoice yang dibuat langsung di ERP. Hasil impor tidak bisa diganti otomatis.");
        }
        if (Customer::whereNotNull('password')->exists()) {
            throw new \RuntimeException('Sudah ada customer yang punya akun member. Hasil impor tidak bisa diganti otomatis.');
        }
        DB::transaction(function () {
            $rentalIds = Rental::pluck('id');
            $paymentIds = RentalPayment::pluck('id');
            Journal::where(fn ($q) => $q->where('sourceable_type', Rental::class)->whereIn('sourceable_id', $rentalIds))
                ->orWhere(fn ($q) => $q->where('sourceable_type', RentalPayment::class)->whereIn('sourceable_id', $paymentIds))
                ->delete();
            RentalUnit::whereIn('id', RentalItem::whereIn('rental_id', $rentalIds)->pluck('rental_unit_id'))->where('status', 'disewa')->update(['status' => 'tersedia']);
            Rental::query()->delete();
            Customer::query()->delete();
            RentalUnit::where('code', 'like', 'ARS-%')->where('is_active', false)->delete();
        });
        $this->log[] = 'Hasil impor kasir sebelumnya dihapus.';
    }

    private function val(Worksheet $ws, string $col, int $row): mixed
    {
        $cell = $ws->getCell($col.$row);
        $v = $cell->getValue();
        if (is_string($v) && str_starts_with($v, '=')) {
            $v = $cell->getOldCalculatedValue();
        }
        if ($v instanceof RichText) {
            $v = $v->getPlainText();
        }

        return is_string($v) ? trim($v) : $v;
    }

    private function text(Worksheet $ws, string $col, int $row): ?string
    {
        $v = $this->val($ws, $col, $row);
        $v = is_float($v) && floor($v) == $v ? (string) (int) $v : (string) $v;
        $v = trim(preg_replace('/\s+/', ' ', $v));

        return $v === '' || $v === '-' ? null : $v;
    }

    private function normalizeName(?string $name): string
    {
        return preg_replace('/\s+/', ' ', Str::upper(trim((string) $name)));
    }

    public static function normalizePhone(mixed $raw): ?string
    {
        $digits = preg_replace('/\D/', '', is_float($raw) ? number_format($raw, 0, '', '') : (string) $raw);
        if (strlen($digits) < 8) {
            return null;
        }
        if (str_starts_with($digits, '62')) {
            $digits = '0'.substr($digits, 2);
        } elseif (! str_starts_with($digits, '0')) {
            $digits = '0'.$digits;
        }

        return substr($digits, 0, 20);
    }

    private function importCustomers(Worksheet $ws): void
    {
        $count = 0;
        $members = 0;
        $blacklisted = 0;
        $last = $ws->getHighestDataRow();
        for ($r = 7; $r <= $last; $r++) {
            $name = $this->text($ws, 'E', $r);
            $legacy = $this->text($ws, 'C', $r);
            if (! $name || ! $legacy) {
                continue;
            }
            $status = Str::upper((string) $this->text($ws, 'R', $r));
            $isMember = str_starts_with($status, 'MEMBER');
            $isBlacklisted = str_contains(str_replace(' ', '', $status), 'BLACKLIST');
            $discount = $this->val($ws, 'Q', $r);
            $instagram = $this->text($ws, 'O', $r);
            if ($instagram && preg_match('#instagram\.com/([A-Za-z0-9._]+)#i', $instagram, $m)) {
                $instagram = '@'.$m[1];
            } elseif ($instagram && str_starts_with($instagram, 'http')) {
                $instagram = null;
            }
            $sourceRaw = Str::lower((string) $this->text($ws, 'P', $r));
            $source = null;
            foreach (self::SOURCE_MAP as $needle => $key) {
                if ($sourceRaw !== '' && str_contains($sourceRaw, $needle)) {
                    $source = $key;
                    break;
                }
            }
            $secondPhone = self::normalizePhone($this->val($ws, 'I', $r));
            $notes = array_filter([
                "No. pelanggan lama: $legacy",
                ($nick = $this->text($ws, 'D', $r)) ? "Panggilan: $nick" : null,
                ($org = $this->text($ws, 'G', $r)) ? "Instansi: $org" : null,
                ($pj = $this->text($ws, 'F', $r)) ? "PJ: $pj" : null,
                $secondPhone ? 'Telp 2: '.$secondPhone.' ('.implode(', ', array_filter([$this->text($ws, 'J', $r), $this->text($ws, 'K', $r)])).')' : null,
                ($note = $this->text($ws, 'S', $r)) ? $note : null,
                ($drive = $this->text($ws, 'T', $r)) && str_contains($drive, 'drive.google') ? "Dokumen: $drive" : null,
                $status === 'NO VERIFIED' ? 'Belum terverifikasi' : null,
                $sourceRaw !== '' && ! $source ? 'Sumber: '.$this->text($ws, 'P', $r) : null,
            ]);
            $customer = Customer::create([
                'name' => Str::limit($name, 250, ''),
                'phone' => self::normalizePhone($this->val($ws, 'H', $r)),
                'instagram' => $instagram ? Str::limit($instagram, 250, '') : null,
                'address' => implode(', ', array_filter([$this->text($ws, 'L', $r), $this->text($ws, 'M', $r), $this->text($ws, 'N', $r)])) ?: null,
                'is_member' => $isMember,
                'is_blacklisted' => $isBlacklisted,
                'source' => $source ?? ($sourceRaw !== '' ? 'lainnya' : null),
                'tags' => is_numeric($discount) && $discount > 0 ? 'diskon '.round($discount * 100).'%' : null,
                'notes' => implode("\n", $notes),
            ]);
            $this->customerByLegacy[$legacy] = $customer->id;
            $count++;
            $members += (int) $isMember;
            $blacklisted += (int) $isBlacklisted;
        }
        $this->log[] = "Customer: $count diimpor ($members member, $blacklisted blacklist).";
    }

    /** @return array<string, true> nomor invoice yang masih dipantau sebagai belum lunas */
    private function trackedReceivables(?Worksheet $ws): array
    {
        $numbers = [];
        if ($ws) {
            for ($r = 7; $r <= $ws->getHighestDataRow(); $r++) {
                $n = $this->text($ws, 'B', $r);
                if ($n && ctype_digit($n)) {
                    $numbers[$n] = true;
                }
            }
        }

        return $numbers;
    }

    private function dateTime(mixed $date, mixed $time): ?Carbon
    {
        if (! is_numeric($date) || $date < 20000) {
            return null;
        }
        $d = Carbon::instance(ExcelDate::excelToDateTimeObject((float) floor($date)));
        if (is_numeric($time) && $time < 1) {
            return $d->addMinutes((int) round($time * 1440));
        }
        if (preg_match('/^(\d{1,2})[.:](\d{2})/', (string) $time, $m)) {
            return $d->setTime(min(23, (int) $m[1]), min(59, (int) $m[2]));
        }

        return $d->setTime(9, 0);
    }

    private function timestamp(mixed $v): ?Carbon
    {
        return is_numeric($v) && $v > 20000 ? Carbon::instance(ExcelDate::excelToDateTimeObject((float) $v)) : null;
    }

    private function unitFor(string $name, float $price): int
    {
        if (! $this->unitByName) {
            $this->unitByName = RentalUnit::pluck('id', 'name')->mapWithKeys(fn ($id, $n) => [$this->normalizeName($n) => $id])->all();
        }
        $key = $this->normalizeName($name);
        if (! isset($this->unitByName[$key])) {
            $this->archivedUnits++;
            $unit = RentalUnit::create([
                'code' => sprintf('ARS-%04d', $this->archivedUnits), 'name' => Str::limit($name, 250, ''), 'price_24h' => $price,
                'is_active' => false, 'notes' => 'Unit arsip dari invoice lama (nama tidak ada di inventory sekarang).',
            ]);
            $this->unitByName[$key] = $unit->id;
        }

        return $this->unitByName[$key];
    }

    private function rateType(?string $duration): string
    {
        $d = Str::lower((string) $duration);

        return match (true) {
            str_contains($d, '12 jam') => '12h',
            str_contains($d, '6 jam') => '6h',
            default => '24h',
        };
    }

    /** @param array<string, true> $tracked */
    private function importInvoices(Worksheet $ws, array $tracked): void
    {
        $stats = ['history' => 0, 'journaled' => 0, 'opening_ar' => 0.0, 'written_off' => 0, 'written_off_sum' => 0.0, 'open' => 0, 'new_customers' => 0, 'skipped' => 0];
        $rows = [];
        for ($r = 3; $r <= $ws->getHighestDataRow(); $r++) {
            $number = $this->text($ws, 'B', $r);
            if (! $number || ! ctype_digit($number)) {
                continue;
            }
            $rows[] = $r;
        }
        // Urut tanggal ambil supaya status unit & jurnal mengikuti kronologi
        usort($rows, fn ($a, $b) => ($this->val($ws, 'R', $a) <=> $this->val($ws, 'R', $b)) ?: ($a <=> $b));

        $seen = [];
        foreach ($rows as $r) {
            $number = $this->text($ws, 'B', $r);
            $pickup = $this->dateTime($this->val($ws, 'R', $r), $this->val($ws, 'S', $r));
            if (isset($seen[$number]) || ! $pickup) {
                $stats['skipped']++;

                continue;
            }
            $seen[$number] = true;
            $due = $this->dateTime($this->val($ws, 'T', $r), $this->val($ws, 'U', $r)) ?? $pickup->copy()->addDay();
            if ($due->lte($pickup)) {
                $due = $pickup->copy()->addHours(12);
            }

            $customerId = $this->customerByLegacy[$this->text($ws, 'F', $r) ?? ''] ?? null;
            if (! $customerId) {
                $name = $this->text($ws, 'E', $r) ?? 'Tanpa nama';
                $customerId = Customer::where('name', $name)->value('id')
                    ?? tap(Customer::create(['name' => $name, 'notes' => 'Dibuat dari invoice lama (tidak ada di DATA CUSTOMER).']), function () use (&$stats) {
                        $stats['new_customers']++;
                    })->id;
            }

            $multiplier = max(1, (float) ($this->val($ws, 'W', $r) ?: 1));
            $rateType = $this->rateType($this->text($ws, 'V', $r));
            $items = [];
            foreach (self::ITEM_COLUMNS as $i => $col) {
                $name = $this->text($ws, $col, $r);
                if (! $name) {
                    continue;
                }
                $price = (float) $this->val($ws, self::PRICE_COLUMNS[$i], $r);
                $items[] = ['rental_unit_id' => $this->unitFor($name, $price), 'rate_type' => $rateType, 'unit_price' => $price, 'quantity' => $multiplier, 'subtotal' => $price * $multiplier];
            }
            $listTotal = array_sum(array_column($items, 'subtotal'));
            $gross = (float) $this->val($ws, 'X', $r) > 0 ? (float) $this->val($ws, 'X', $r) : $listTotal;
            if (! $items) {
                $items[] = ['rental_unit_id' => $this->unitFor('Item tidak tercatat (impor)', 0), 'rate_type' => $rateType, 'unit_price' => $gross, 'quantity' => 1, 'subtotal' => $gross];
            } elseif (abs($gross - $listTotal) >= 1) {
                // Harga di invoice diubah manual: selisih dimasukkan ke item terakhir agar subtotal = total kotor invoice
                $lastIndex = array_key_last($items);
                $items[$lastIndex]['subtotal'] += $gross - $listTotal;
                $items[$lastIndex]['unit_price'] = $items[$lastIndex]['subtotal'] / $items[$lastIndex]['quantity'];
            }
            $discount = round($gross * (float) ($this->val($ws, 'Y', $r) ?: 0));

            $legacyStatus = Str::upper((string) $this->text($ws, 'AG', $r));
            $status = match (true) {
                str_starts_with($legacyStatus, 'DI SEWA') => 'disewa',
                str_starts_with($legacyStatus, 'BOOKING') => 'booking',
                $legacyStatus === '' => $due->isPast() ? 'selesai' : 'booking',
                default => 'selesai',
            };
            $staleBooking = $status === 'booking' && $pickup->lt($this->cutover);
            if ($staleBooking) {
                $status = 'selesai'; // booking lama yang statusnya tidak pernah diperbarui
            }
            $returnedAt = $status === 'selesai' ? ($this->timestamp($this->val($ws, 'AE', $r)) ?? $due->copy()) : null;
            $bookedAt = $this->timestamp($this->val($ws, 'A', $r)) ?? $pickup->copy();

            $payments = [];
            foreach ([['AA', 'AB', $bookedAt], ['AC', 'AD', $returnedAt ?? $pickup]] as [$amountCol, $methodCol, $paidAt]) {
                $amount = (float) $this->val($ws, $amountCol, $r);
                if ($amount <= 0) {
                    continue;
                }
                $method = Str::lower((string) $this->text($ws, $methodCol, $r));
                $code = self::PAYMENT_ACCOUNT[trim($method)] ?? (str_contains($method, 'bca') || str_contains($method, 'qris') ? '11200' : '11100');
                $payments[] = ['amount' => $amount, 'account_code' => $code, 'paid_at' => $paidAt->copy(), 'method' => $method ?: 'tunai'];
            }
            $paid = array_sum(array_column($payments, 'amount'));
            $net = $gross - $discount;
            $residual = round($net - $paid, 2);

            $isHistory = $pickup->lt($this->cutover);
            $notes = [];
            if ($residual > 0 && $status === 'selesai' && $isHistory && ! isset($tracked[$number])) {
                // Sisa lama yang tidak lagi dipantau: tidak ditagih, dicatat sebagai diskon tambahan
                $discount += $residual;
                $notes[] = 'Sisa lama '.rupiah($residual).' tidak ditagih (impor).';
                $stats['written_off']++;
                $stats['written_off_sum'] += $residual;
                $residual = 0;
            }
            $notes = array_merge([
                "Impor kasir lama. Status lama: $legacyStatus".($staleBooking ? ' (tidak diperbarui, dianggap selesai)' : '').'.',
                'CS: '.($this->text($ws, 'C', $r) ?? '-').' · Gudang: '.($this->text($ws, 'D', $r) ?? '-').(($pj = $this->text($ws, 'AF', $r)) ? " · PJ kembali: $pj" : ''),
            ], $notes, array_filter([$this->text($ws, 'Q', $r)]));

            $rental = Rental::create([
                'number' => $number, 'customer_id' => $customerId, 'pickup_at' => $pickup, 'due_at' => $due,
                'picked_up_at' => $status === 'booking' ? null : $pickup, 'returned_at' => $returnedAt,
                'status' => $isHistory || $status === 'booking' ? $status : 'booking',
                'has_issue' => $legacyStatus === 'BERMASALAH',
                'subtotal' => $gross, 'discount' => $discount, 'total' => $gross - $discount, 'paid' => $paid,
                'guarantee' => null, 'guarantee_returned_at' => $returnedAt, 'notes' => implode("\n", $notes),
            ]);
            foreach ($items as $item) {
                RentalItem::create($item + ['rental_id' => $rental->id, 'return_condition' => $status === 'selesai' ? 'normal' : null]);
            }

            if ($isHistory) {
                $this->importHistoryPayments($rental, $payments, $residual, $stats);
                $stats['history']++;
            } else {
                $this->importJournaledRental($rental, $payments, $status, $pickup, $returnedAt);
                $stats['journaled']++;
            }
            if ($residual > 0) {
                $stats['open']++;
            }
        }

        // Unit yang sedang dibawa customer
        RentalUnit::whereIn('id', RentalItem::whereHas('rental', fn ($q) => $q->where('status', 'disewa'))->pluck('rental_unit_id'))->update(['status' => 'disewa']);

        $this->log[] = "Invoice: {$stats['history']} riwayat sebelum ".$this->cutover->format('d/m/Y').", {$stats['journaled']} dijurnal sejak tanggal itu, {$stats['skipped']} baris dilewati (nomor ganda/tanpa tanggal).";
        $this->log[] = "Piutang terbuka: {$stats['open']} invoice; saldo awal piutang per ".$this->openingDate->format('d/m/Y').': '.rupiah($stats['opening_ar']).'.';
        $this->log[] = "Sisa lama tidak ditagih: {$stats['written_off']} invoice, ".rupiah($stats['written_off_sum']).'.';
        $this->log[] = "Unit arsip dibuat untuk nama alat yang tidak ada di inventory: {$this->archivedUnits}. Customer dibuat dari invoice: {$stats['new_customers']}.";
    }

    /**
     * Invoice sebelum cutover: pembayaran sebelum cutover hanya dicatat (tanpa jurnal); yang sejak cutover dijurnal.
     * Sisa yang masih ditagih per H-1 menjadi saldo awal piutang.
     *
     * @param  list<array{amount: float, account_code: string, paid_at: Carbon, method: string}>  $payments
     * @param  array<string, mixed>  $stats
     */
    private function importHistoryPayments(Rental $rental, array $payments, float $residual, array &$stats): void
    {
        $paidAfterCutover = 0.0;
        foreach ($payments as $p) {
            $payment = RentalPayment::create([
                'rental_id' => $rental->id, 'paid_at' => $p['paid_at'], 'amount' => $p['amount'],
                'account_id' => Account::byCode($p['account_code'])->id, 'type' => 'pembayaran', 'notes' => 'Impor kasir lama ('.$p['method'].')',
            ]);
            if ($p['paid_at']->gte($this->cutover)) {
                $paidAfterCutover += $p['amount'];
                $journal = $this->journals->post($p['paid_at'], "Pembayaran sewa {$rental->number} - {$rental->customer->name}", [
                    ['account' => Account::byCode($p['account_code'])->id, 'debit' => $p['amount']],
                    ['account' => 'receivable', 'credit' => $p['amount']],
                ], 'rental_payment', $payment);
                $payment->update(['journal_id' => $journal->id]);
            }
        }
        $openingReceivable = $residual + $paidAfterCutover;
        if ($openingReceivable > 0) {
            $this->journals->post($this->openingDate, "Saldo awal piutang {$rental->number} - {$rental->customer->name}", [
                ['account' => 'receivable', 'debit' => $openingReceivable],
                ['account' => 'opening_equity', 'credit' => $openingReceivable],
            ], 'opening', $rental);
            $stats['opening_ar'] += $openingReceivable;
        }
    }

    /**
     * Invoice sejak cutover: DP -> uang muka, ambil alat -> pendapatan, pembayaran setelah ambil -> piutang.
     *
     * @param  list<array{amount: float, account_code: string, paid_at: Carbon, method: string}>  $payments
     */
    private function importJournaledRental(Rental $rental, array $payments, string $status, Carbon $pickup, ?Carbon $returnedAt): void
    {
        $label = "{$rental->number} - {$rental->customer->name}";
        $deposit = 0.0;
        $after = [];
        foreach ($payments as $p) {
            if ($status !== 'booking' && $p['paid_at']->gte($pickup)) {
                $after[] = $p;

                continue;
            }
            $payment = RentalPayment::create([
                'rental_id' => $rental->id, 'paid_at' => $p['paid_at'], 'amount' => $p['amount'],
                'account_id' => Account::byCode($p['account_code'])->id, 'type' => 'dp', 'notes' => 'Impor kasir lama ('.$p['method'].')',
            ]);
            $journal = $p['paid_at']->lt($this->cutover)
                ? $this->journals->post($this->openingDate, "Saldo awal DP $label", [
                    ['account' => 'opening_equity', 'debit' => $p['amount']],
                    ['account' => 'customer_deposit', 'credit' => $p['amount']],
                ], 'opening', $payment)
                : $this->journals->post($p['paid_at'], "DP sewa $label", [
                    ['account' => Account::byCode($p['account_code'])->id, 'debit' => $p['amount']],
                    ['account' => 'customer_deposit', 'credit' => $p['amount']],
                ], 'rental_payment', $payment);
            $payment->update(['journal_id' => $journal->id]);
            $deposit += $p['amount'];
        }
        if ($status === 'booking') {
            return;
        }

        if ((float) $rental->subtotal <= 0) {
            $rental->update(['status' => $status]); // sewa gratis: tidak ada pendapatan untuk dijurnal
        }
        $net = (float) $rental->subtotal - (float) $rental->discount;
        $usedDeposit = min($deposit, $net);
        $journal = (float) $rental->subtotal <= 0 ? null : $this->journals->post($pickup, "Pendapatan sewa $label", [
            ['account' => 'customer_deposit', 'debit' => $usedDeposit, 'memo' => 'DP dipakai'],
            ['account' => 'receivable', 'debit' => $net - $usedDeposit],
            ['account' => 'rental_discount', 'debit' => (float) $rental->discount],
            ['account' => 'rental_revenue', 'credit' => (float) $rental->subtotal],
        ], 'rental', $rental);
        $rental->update(['status' => $status, 'revenue_journal_id' => $journal?->id]);

        foreach ($after as $p) {
            $payment = RentalPayment::create([
                'rental_id' => $rental->id, 'paid_at' => $p['paid_at'], 'amount' => $p['amount'],
                'account_id' => Account::byCode($p['account_code'])->id, 'type' => 'pembayaran', 'notes' => 'Impor kasir lama ('.$p['method'].')',
            ]);
            $journal = $this->journals->post($p['paid_at'], "Pembayaran sewa $label", [
                ['account' => Account::byCode($p['account_code'])->id, 'debit' => $p['amount']],
                ['account' => 'receivable', 'credit' => $p['amount']],
            ], 'rental_payment', $payment);
            $payment->update(['journal_id' => $journal->id]);
        }
    }
}
