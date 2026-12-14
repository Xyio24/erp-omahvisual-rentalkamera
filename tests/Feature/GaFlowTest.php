<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\CctvCamera;
use App\Models\GaRequest;
use App\Models\Journal;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\LedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class GaFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $akuntan;

    private User $ga;

    private User $kasir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->owner = User::where('role', 'owner')->first();
        $this->akuntan = User::create(['name' => 'Akuntan', 'email' => 'akt@x.test', 'password' => 'password123', 'role' => 'akuntan']);
        $this->ga = User::create(['name' => 'Staf GA', 'email' => 'ga@x.test', 'password' => 'password123', 'role' => 'ga']);
        $this->kasir = User::create(['name' => 'Kasir', 'email' => 'ksr@x.test', 'password' => 'password123', 'role' => 'kasir']);
    }

    private function bal(string $code): float
    {
        return app(LedgerService::class)->balance(Account::byCode($code), null, '2026-12-31');
    }

    private function submit(User $by, array $data): GaRequest
    {
        $this->actingAs($by)->post(route('ga-requests.store'), $data + [
            'date' => '2026-12-15', 'priority' => 'normal', 'estimated_cost' => 500000,
        ])->assertSessionHasNoErrors();

        return GaRequest::latest('id')->first();
    }

    public function test_cctv_request_flows_from_submit_to_expense_journal(): void
    {
        $cam = CctvCamera::create(['code' => 'CAM-01', 'name' => 'Gudang']);
        $req = $this->submit($this->kasir, ['category' => 'cctv', 'title' => 'Kamera gudang mati', 'cctv_camera_id' => $cam->id]);
        $this->assertSame('diajukan', $req->status);
        $this->assertSame('bermasalah', $cam->fresh()->status);

        // Kasir & akuntan tidak boleh approve; akuntan tidak boleh realisasi sebelum disetujui
        $this->actingAs($this->kasir)->post(route('ga-requests.approve', $req))->assertForbidden();
        $this->actingAs($this->akuntan)->post(route('ga-requests.approve', $req))->assertForbidden();
        $this->actingAs($this->akuntan)->post(route('ga-requests.realize', $req), [
            'realized_date' => '2026-12-16', 'actual_cost' => 450000, 'realization_type' => 'beban',
            'payment_account_id' => Account::byCode('11100')->id, 'expense_account_id' => Account::byCode('68000')->id,
        ])->assertSessionHasErrors('status');

        $this->actingAs($this->owner)->post(route('ga-requests.approve', $req), ['approved_amount' => 500000])->assertSessionHasNoErrors();
        $this->assertSame('disetujui', $req->fresh()->status);
        $this->assertSame('perbaikan', $cam->fresh()->status);

        $this->actingAs($this->akuntan)->post(route('ga-requests.realize', $req), [
            'realized_date' => '2026-12-16', 'actual_cost' => 450000, 'realization_type' => 'beban',
            'payment_account_id' => Account::byCode('11100')->id, 'expense_account_id' => Account::byCode('68000')->id,
        ])->assertSessionHasNoErrors();

        $req->refresh();
        $this->assertSame('selesai', $req->status);
        $this->assertSame('aktif', $cam->fresh()->status);
        $this->assertSame('ga_request', $req->journal->source);
        $this->assertEqualsWithDelta(450000, $this->bal('68000'), 0.01);
        $this->assertEqualsWithDelta(-450000, $this->bal('11100'), 0.01);

        // Batalkan realisasi: jurnal hilang, kembali disetujui
        $this->actingAs($this->akuntan)->post(route('ga-requests.unrealize', $req))->assertSessionHasNoErrors();
        $this->assertSame('disetujui', $req->fresh()->status);
        $this->assertSame(0, Journal::where('source', 'ga_request')->count());
        $this->assertEqualsWithDelta(0, $this->bal('68000'), 0.01);
    }

    public function test_procurement_realized_as_fixed_asset(): void
    {
        $req = $this->submit($this->ga, ['category' => 'pengadaan', 'title' => 'Rak besi gudang']);
        $this->actingAs($this->owner)->post(route('ga-requests.approve', $req));
        $cat = AssetCategory::where('name', 'Perlengkapan Kantor')->first();

        $this->actingAs($this->akuntan)->post(route('ga-requests.realize', $req), [
            'realized_date' => '2026-12-16', 'actual_cost' => 2400000, 'realization_type' => 'aset',
            'payment_account_id' => Account::byCode('11200')->id, 'asset_category_id' => $cat->id, 'asset_name' => 'Rak besi 5 susun',
        ])->assertSessionHasNoErrors();

        $req->refresh();
        $asset = $req->resultAsset;
        $this->assertNotNull($asset);
        $this->assertSame('Rak besi 5 susun', $asset->name);
        $this->assertSame(48, (int) $asset->useful_life_months);
        $this->assertEqualsWithDelta(2400000, $this->bal('12100'), 0.01);
        $this->assertEqualsWithDelta(-2400000, $this->bal('11200'), 0.01);

        $this->actingAs($this->akuntan)->post(route('ga-requests.unrealize', $req))->assertSessionHasNoErrors();
        $this->assertNull(Asset::find($asset->id));
        $this->assertEqualsWithDelta(0, $this->bal('12100'), 0.01);
    }

    public function test_vehicle_purchase_goes_to_vehicle_accounts_and_depreciates(): void
    {
        $req = $this->submit($this->ga, ['category' => 'kendaraan', 'title' => 'Beli motor operasional']);
        $this->actingAs($this->owner)->post(route('ga-requests.approve', $req));
        $this->actingAs($this->akuntan)->get(route('ga-requests.show', $req))->assertOk();
        $cat = AssetCategory::where('name', 'Kendaraan')->first();
        $this->assertSame(96, (int) $cat->default_life_months);

        $this->actingAs($this->akuntan)->post(route('ga-requests.realize', $req), [
            'realized_date' => '2026-12-10', 'actual_cost' => 19200000, 'realization_type' => 'aset',
            'payment_account_id' => Account::byCode('11200')->id, 'asset_category_id' => $cat->id,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertEqualsWithDelta(19200000, $this->bal('12300'), 0.01);
        $this->assertSame(200000.0, $req->fresh()->resultAsset->monthlyDepreciation()); // 19,2 jt / 96
        $this->assertNotNull(AssetCategory::where('name', 'Peralatan Keamanan (CCTV)')->first());
    }

    public function test_rejection_requires_reason_and_requester_sees_only_own(): void
    {
        $req = $this->submit($this->kasir, ['category' => 'maintenance', 'title' => 'AC bocor']);
        $other = $this->submit($this->ga, ['category' => 'lainnya', 'title' => 'Galon']);

        $this->actingAs($this->owner)->post(route('ga-requests.reject', $req), [])->assertSessionHasErrors('approval_note');
        $this->actingAs($this->owner)->post(route('ga-requests.reject', $req), ['approval_note' => 'Pakai teknisi langganan'])->assertSessionHasNoErrors();
        $this->assertSame('ditolak', $req->fresh()->status);

        $this->actingAs($this->kasir)->get(route('ga-requests.show', $other))->assertForbidden();
        $this->actingAs($this->kasir)->get(route('ga-requests.show', $req))->assertOk();
        $this->actingAs($this->kasir)->get(route('ga-requests.index', ['status' => '']))->assertOk()->assertSee('AC bocor')->assertDontSee('Galon');
        // menu CCTV & kendaraan khusus GA
        $this->actingAs($this->kasir)->get(route('cctv.index'))->assertForbidden();
        $this->actingAs($this->ga)->get(route('cctv.index'))->assertOk();
    }

    public function test_vehicle_logs_journal_and_reminders(): void
    {
        $this->actingAs($this->ga)->post(route('vehicles.store'), [
            'plate_number' => 'N 1234 AB', 'name' => 'Grand Max', 'type' => 'mobil', 'status' => 'aktif',
            'tax_due_date' => '2026-12-30', 'current_km' => 20000, 'last_service_km' => 15500, 'service_interval_km' => 5000,
        ])->assertSessionHasNoErrors();
        $v = Vehicle::first();

        $labels = array_column($v->reminders(), 'label');
        $this->assertContains('Pajak tahunan', $labels);
        $this->assertContains('Servis berkala', $labels); // 20.000 >= 20.500 - 500

        $this->actingAs($this->ga)->post(route('vehicles.logs.store', $v), [
            'date' => '2026-12-15', 'type' => 'bbm', 'km' => 20150, 'amount' => 200000,
            'payment_account_id' => Account::byCode('11100')->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame(20150, (int) $v->fresh()->current_km);
        $this->assertEqualsWithDelta(200000, $this->bal('64000'), 0.01);

        // Servis lewat pengajuan → log servis & reset jadwal servis
        $req = $this->submit($this->ga, ['category' => 'kendaraan', 'title' => 'Servis 20rb', 'vehicle_id' => $v->id]);
        $this->actingAs($this->owner)->post(route('ga-requests.approve', $req));
        $this->actingAs($this->akuntan)->post(route('ga-requests.realize', $req), [
            'realized_date' => '2026-12-17', 'actual_cost' => 750000, 'realization_type' => 'beban', 'vehicle_km' => 20300,
            'payment_account_id' => Account::byCode('11100')->id, 'expense_account_id' => Account::byCode('64000')->id,
        ])->assertSessionHasNoErrors();
        $v->refresh();
        $this->assertSame(20300, (int) $v->last_service_km);
        $this->assertSame('2026-12-17', $v->last_service_date->toDateString());
        $this->assertNotContains('Servis berkala', array_column($v->reminders(), 'label'));
        $this->assertEqualsWithDelta(950000, $this->bal('64000'), 0.01);

        $this->actingAs($this->ga)->get(route('dashboard'))->assertOk()->assertSee('N 1234 AB');
    }

    public function test_cctv_check_marks_problem_cameras(): void
    {
        $a = CctvCamera::create(['code' => 'CAM-01', 'name' => 'Depan']);
        $b = CctvCamera::create(['code' => 'CAM-02', 'name' => 'Gudang', 'status' => 'bermasalah']);

        $this->actingAs($this->ga)->post(route('cctv.check.store'), [
            'checked_at' => '2026-12-15 09:00', 'recorder_ok' => 1, 'recording_days' => 14,
            'items' => [$a->id => ['result' => 'offline'], $b->id => ['result' => 'ok']],
        ])->assertSessionHasNoErrors();

        $this->assertSame('bermasalah', $a->fresh()->status);
        $this->assertSame('aktif', $b->fresh()->status);
        $this->actingAs($this->ga)->get(route('cctv.index'))->assertOk()->assertSee('Ajukan perbaikan');
    }

    public function test_pages_render(): void
    {
        $cam = CctvCamera::create(['code' => 'CAM-01', 'name' => 'Depan']);
        $v = Vehicle::create(['plate_number' => 'N 1 A', 'name' => 'Motor']);
        $req = $this->submit($this->ga, ['category' => 'cctv', 'title' => 'Tes', 'cctv_camera_id' => $cam->id]);
        foreach ([$this->owner, $this->akuntan, $this->ga] as $u) {
            $this->actingAs($u)->get(route('ga-requests.index'))->assertOk();
            $this->actingAs($u)->get(route('ga-requests.show', $req))->assertOk();
            $this->actingAs($u)->get(route('ga-requests.create'))->assertOk();
            $this->actingAs($u)->get(route('dashboard'))->assertOk();
        }
        $this->actingAs($this->owner)->get(route('ga-requests.show', $req))->assertSee('Setujui');
        $this->actingAs($this->ga)->get(route('cctv.show', $cam))->assertOk();
        $this->actingAs($this->ga)->get(route('cctv.check'))->assertOk();
        $this->actingAs($this->ga)->get(route('cctv.create'))->assertOk();
        $this->actingAs($this->ga)->get(route('vehicles.index'))->assertOk();
        $this->actingAs($this->ga)->get(route('vehicles.show', $v))->assertOk();
        $this->actingAs($this->ga)->get(route('vehicles.create'))->assertOk();
        $this->actingAs($this->owner)->post(route('ga-requests.approve', $req));
        $this->actingAs($this->akuntan)->get(route('ga-requests.show', $req))->assertOk()->assertSee('Simpan realisasi');
    }
}
