<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\JournalLine;
use App\Models\Rental;
use App\Models\RentalUnit;
use App\Services\KasirImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** Impor spreadsheet kasir lama dengan workbook fiktif berformat sama. */
class KasirImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Carbon::setTestNow('2026-12-18 20:00:00');
        RentalUnit::create(['code' => 'KAM-001', 'name' => 'Kamera Fiktif No 1', 'price_24h' => 100000]);
    }

    private function workbook(): string
    {
        $book = new Spreadsheet;
        $customers = $book->getActiveSheet()->setTitle('DATA CUSTOMER');
        $customers->fromArray(['', '', 'C1', '', 'Pelanggan Satu', '', '', 81200000001, '', '', '', 'Jl. Contoh', '', '', 'https://www.instagram.com/contoh_satu/', 'Instagram', 0.1, 'MEMBER'], null, 'A7');
        $customers->fromArray(['', '', 'C2', '', 'Pelanggan Dua', '', '', 81200000002, '', '', '', '', '', '', '', '', 0, 'BLACK LIST'], null, 'A8');

        $invoices = $book->createSheet()->setTitle('History invoice Data Base');
        $row = fn (int $no, string $cust, string $pickup, string $due, float $gross, float $disc, float $dp, string $method, float $settle, string $status, string $item = 'Kamera Fiktif No 1') => [
            ExcelDate::PHPToExcel(Carbon::parse($pickup)->subDay()), $no, 'CS Fiktif', 'Gudang Fiktif', '', $cust, $item, '', '', '', '', '', '', '', '', '', '',
            floor(ExcelDate::PHPToExcel(Carbon::parse($pickup))), '10.00', floor(ExcelDate::PHPToExcel(Carbon::parse($due))), '10.00', '24 Jam', 1,
            $gross, $disc, 0, $dp, $method, $settle, $settle ? 'BCA' : '', '', '', $status, $gross,
        ];
        $invoices->fromArray($row(100, 'C1', '2026-10-01', '2026-10-02', 100000, 0, 40000, 'Tunai', 0, 'AMAN BLM LNS'), null, 'A3');   // dipantau -> piutang awal
        $invoices->fromArray($row(101, 'C2', '2026-10-05', '2026-10-06', 100000, 0, 70000, 'Tunai', 0, 'AMAN BLM LNS'), null, 'A4');   // tidak dipantau -> tidak ditagih
        $invoices->fromArray($row(102, 'C1', '2026-12-10', '2026-12-11', 200000, 0.1, 50000, 'Qris', 130000, 'AMAN LNS', 'Lensa Lama'), null, 'A5');
        $invoices->fromArray($row(103, 'C2', '2026-12-18', '2026-12-20', 100000, 0, 30000, 'Tunai', 0, 'DI SEWA BLM LNS'), null, 'A6');

        $tracked = $book->createSheet()->setTitle('INVOICE BLM LNS');
        $tracked->setCellValue('B7', 100);

        $path = tempnam(sys_get_temp_dir(), 'kasir').'.xlsx';
        (new Xlsx($book))->save($path);

        return $path;
    }

    public function test_imports_customers_history_receivables_and_december_journals_and_can_replace_preview(): void
    {
        $path = $this->workbook();
        app(KasirImportService::class)->import($path, Carbon::parse('2026-12-01'));

        $member = Customer::where('name', 'Pelanggan Satu')->first();
        $this->assertSame(['081200000001', '@contoh_satu', true, 'diskon 10%'], [$member->phone, $member->instagram, $member->is_member, $member->tags]);
        $this->assertTrue(Customer::where('name', 'Pelanggan Dua')->value('is_blacklisted'));

        $this->assertEquals(60000, Rental::where('number', '100')->first()->balance());
        $this->assertEquals(0, Rental::where('number', '101')->first()->balance());
        $this->assertSame('selesai', Rental::where('number', '102')->value('status'));
        $this->assertSame('disewa', Rental::where('number', '103')->value('status'));
        $this->assertSame('disewa', RentalUnit::where('code', 'KAM-001')->value('status'));
        $this->assertFalse((bool) RentalUnit::where('name', 'Lensa Lama')->value('is_active'));

        $receivable = fn () => (float) JournalLine::whereHas('account', fn ($q) => $q->where('code', '11400'))->selectRaw('SUM(debit - credit) as b')->value('b');
        $this->assertEquals(60000 + 70000, $receivable()); // piutang awal 100 + sisa sewa 103
        $this->assertEquals(0, (float) JournalLine::selectRaw('SUM(debit - credit) as b')->value('b'));

        app(KasirImportService::class)->import($path, Carbon::parse('2026-12-01'), replace: true);
        $this->assertSame([2, 4], [Customer::count(), Rental::count()]);
        $this->assertEquals(130000, $receivable());

        Rental::where('number', '103')->update(['notes' => 'Dibuat di ERP']);
        $this->expectException(\RuntimeException::class);
        app(KasirImportService::class)->import($path, Carbon::parse('2026-12-01'), replace: true);
    }
}
