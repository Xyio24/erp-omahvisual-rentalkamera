<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\CatalogProduct;
use App\Models\Customer;
use App\Models\PaymentProof;
use App\Models\Rental;
use App\Models\RentalUnit;
use App\Models\Setting;
use App\Models\UnitBlock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** Katalog publik, akun member, booking online & verifikasi bukti transfer. Data fiktif. */
class OnlineBookingTest extends TestCase
{
    use RefreshDatabase;

    private CatalogProduct $product;

    /** @var list<RentalUnit> */
    private array $units = [];

    private User $kasir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
        Carbon::setTestNow('2026-12-18 10:00:00');
        Setting::put(['policy_online_payment_hours' => 3, 'policy_online_min_dp_percent' => 50, 'policy_online_min_lead_hours' => 3]);
        $this->kasir = User::create(['name' => 'Kasir Uji', 'email' => 'kasir@contoh.test', 'password' => 'x-password', 'role' => 'kasir']);
        $this->product = CatalogProduct::create(['slug' => 'kamera-fiktif', 'name' => 'Kamera Fiktif', 'category' => 'Kamera', 'is_published' => true]);
        foreach (range(1, 2) as $i) {
            $this->units[] = RentalUnit::create(['code' => "K-$i", 'name' => "Kamera Fiktif #$i", 'price_24h' => 100000, 'catalog_product_id' => $this->product->id]);
        }
    }

    private function member(string $phone = '081234500001'): Customer
    {
        return Customer::create(['name' => 'Member Fiktif', 'phone' => $phone, 'password' => 'rahasia-123']);
    }

    /** Isi keranjang (jadwal + produk) lalu checkout sebagai member. */
    private function checkout(Customer $member, int $qty = 1, string $start = '2026-12-20 09:00', string $duration = '2d')
    {
        $this->actingAs($member, 'customer');
        $this->post(route('cart.period'), ['start' => $start, 'duration' => $duration])->assertSessionHasNoErrors();
        $this->post(route('cart.add', $this->product), ['qty' => $qty]);

        return $this->post(route('cart.checkout'), ['agree' => 1]);
    }

    public function test_catalog_is_public_and_hides_unpublished_products(): void
    {
        CatalogProduct::create(['slug' => 'draf', 'name' => 'Produk Draf', 'is_published' => false]);
        $this->get(route('catalog.index'))->assertOk()->assertSee('Kamera Fiktif')->assertDontSee('Produk Draf');
        $this->get(route('catalog.show', 'draf'))->assertNotFound();
    }

    public function test_checkout_requires_member_login(): void
    {
        $this->get(route('member.login'))->assertOk();
        $this->get(route('member.register'))->assertOk();
        $this->post(route('cart.period'), ['start' => '2026-12-20 09:00', 'duration' => '1d']);
        $this->post(route('cart.add', $this->product));
        $this->post(route('cart.checkout'), ['agree' => 1])->assertRedirect(route('member.login'));
        $this->assertSame(0, Rental::count());
    }

    public function test_checkout_holds_schedule_and_prices_from_units(): void
    {
        $this->checkout($this->member(), 2)->assertSessionHasNoErrors();
        $rental = Rental::firstOrFail();

        $this->assertSame('online', $rental->source);
        $this->assertSame('booking', $rental->status);
        $this->assertEquals(400000, $rental->total); // 2 unit × 2 hari × 100.000
        $this->assertSame('2026-12-22 09:00', $rental->due_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-18 13:00', $rental->payment_due_at->format('Y-m-d H:i'));
        $this->get(route('member.bookings.show', $rental))->assertOk()->assertSee($rental->number)->assertSee('Kirim bukti transfer');
        $this->get(route('member.account'))->assertOk()->assertSee($rental->number);
        $this->get(route('cart.show'))->assertOk();

        // Stok habis untuk jadwal yang beririsan
        $this->checkout($this->member('081234500002'), 1, '2026-12-21 09:00', '1d')->assertSessionHasErrors('cart');
        $this->assertSame(1, Rental::count());
    }

    public function test_availability_excludes_blocked_broken_and_repaired_units(): void
    {
        UnitBlock::create(['rental_unit_id' => $this->units[0]->id, 'starts_at' => '2026-12-20 00:00', 'ends_at' => '2026-12-21 00:00', 'reason' => 'Internal']);
        $this->units[1]->update(['status' => 'rusak']);

        $this->checkout($this->member())->assertSessionHasErrors('cart');
        $this->assertSame(0, Rental::count());
    }

    public function test_lead_time_and_blacklist_are_enforced(): void
    {
        $this->checkout($this->member(), 1, '2026-12-18 11:00', '6h')->assertSessionHasErrors('start');

        $banned = $this->member('081234500003');
        $banned->update(['is_blacklisted' => true]);
        $this->checkout($banned)->assertSessionHasErrors('cart');
        $this->assertSame(0, Rental::count());
    }

    public function test_register_blocks_existing_customer_phone_and_activation_link_works(): void
    {
        $old = Customer::create(['name' => 'Pelanggan Lama', 'phone' => '0812-3450-0009']);
        $this->post(route('member.register'), [
            'name' => 'Penyusup', 'phone' => '6281234500009', 'password' => 'rahasia-123', 'password_confirmation' => 'rahasia-123',
        ])->assertSessionHasErrors('phone');
        $this->assertNull($old->fresh()->password);

        $this->actingAs($this->kasir)->post(route('customers.activation-link', $old))->assertSessionHas('activation_link');
        $link = URL::temporarySignedRoute('member.activate', now()->addDays(3), ['customer' => $old->id]);
        $this->post($link, ['password' => 'rahasia-baru', 'password_confirmation' => 'rahasia-baru'])->assertRedirect(route('member.account'));
        $this->assertTrue($old->fresh()->hasAccount());

        // Link tanpa tanda tangan ditolak
        $this->post(route('member.activate', $old), ['password' => 'x-12345678', 'password_confirmation' => 'x-12345678'])->assertForbidden();
    }

    public function test_new_member_can_register_and_login_with_any_phone_format(): void
    {
        $this->post(route('member.register'), [
            'name' => 'Member Baru', 'phone' => '+62 812-3450-0010', 'password' => 'rahasia-123', 'password_confirmation' => 'rahasia-123',
        ])->assertRedirect(route('member.account'));
        $this->assertSame('081234500010', Customer::where('name', 'Member Baru')->value('phone'));

        $this->post(route('member.logout'));
        $this->post(route('member.login'), ['phone' => '6281234500010', 'password' => 'rahasia-123'])->assertRedirect(route('member.account'));
        $this->assertAuthenticated('customer');
    }

    public function test_member_cannot_see_other_members_booking(): void
    {
        $this->checkout($this->member());
        $rental = Rental::firstOrFail();

        $this->actingAs($this->member('081234500004'), 'customer')->get(route('member.bookings.show', $rental))->assertNotFound();
    }

    public function test_proof_upload_and_approval_posts_payment_journal(): void
    {
        $member = $this->member();
        $this->checkout($member);
        $rental = Rental::firstOrFail(); // total 200.000, DP minimal 100.000

        $this->post(route('member.bookings.proof', $rental), ['amount' => 50000, 'file' => UploadedFile::fake()->image('bukti.jpg')])->assertSessionHasErrors('amount');
        $this->post(route('member.bookings.proof', $rental), ['amount' => 100000, 'file' => UploadedFile::fake()->image('bukti.jpg')])->assertSessionHasNoErrors();
        $proof = PaymentProof::firstOrFail();
        Storage::disk('local')->assertExists($proof->file_path);

        // Bukti yang menunggu menahan pembatalan otomatis walau batas bayar lewat
        Carbon::setTestNow('2026-12-18 14:00:00');
        $this->artisan('app:expire-online-bookings')->assertSuccessful();
        $this->assertSame('booking', $rental->fresh()->status);

        $bank = Account::cash()->first();
        $this->actingAs($this->kasir)->post(route('online-bookings.approve', $proof), ['account_id' => $bank->id, 'amount' => 100000])->assertSessionHasNoErrors();
        $this->assertSame('diterima', $proof->fresh()->status);
        $this->assertEquals(100000, $rental->fresh()->paid);
        $this->assertNotNull($rental->payments()->first()->journal_id);

        // Tidak bisa diproses dua kali
        $this->actingAs($this->kasir)->post(route('online-bookings.approve', $proof), ['account_id' => $bank->id, 'amount' => 100000])->assertSessionHasErrors('proof');
        $this->assertEquals(100000, $rental->fresh()->paid);
    }

    public function test_rejected_proof_extends_deadline_and_unpaid_booking_expires(): void
    {
        $this->checkout($this->member());
        $rental = Rental::firstOrFail();
        $this->post(route('member.bookings.proof', $rental), ['amount' => 100000, 'file' => UploadedFile::fake()->image('bukti.jpg')]);

        Carbon::setTestNow('2026-12-18 12:30:00');
        $this->actingAs($this->kasir)->post(route('online-bookings.reject', PaymentProof::first()), ['reject_reason' => 'Nominal tidak masuk'])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-18 15:30', $rental->fresh()->payment_due_at->format('Y-m-d H:i'));

        Carbon::setTestNow('2026-12-18 15:31:00');
        $this->artisan('app:expire-online-bookings')->assertSuccessful();
        $this->assertSame('batal', $rental->fresh()->status);

        // Jadwal terlepas: unit bisa dibooking lagi
        $this->checkout($this->member('081234500005'), 2)->assertSessionHasNoErrors();
    }

    public function test_member_can_cancel_unpaid_booking_only(): void
    {
        $this->checkout($this->member());
        $rental = Rental::firstOrFail();
        $this->post(route('member.bookings.cancel', $rental))->assertSessionHasNoErrors();
        $this->assertSame('batal', $rental->fresh()->status);
    }

    public function test_admin_pages_render_and_are_role_protected(): void
    {
        $this->actingAs($this->kasir)->get(route('online-bookings.index'))->assertOk();
        $this->actingAs($this->kasir)->get(route('catalog-products.index'))->assertOk()->assertSee('Kamera Fiktif');
        $this->actingAs($this->kasir)->get(route('catalog-products.edit', $this->product))->assertOk();
        $gudang = User::create(['name' => 'Gudang', 'email' => 'g@contoh.test', 'password' => 'x-password', 'role' => 'gudang']);
        $this->actingAs($gudang)->get(route('online-bookings.index'))->assertForbidden();
    }

    public function test_generate_products_from_unit_global_names(): void
    {
        RentalUnit::create(['code' => 'L-1', 'name' => 'Lensa 50mm #1', 'global_name' => 'Lensa 50mm', 'price_24h' => 50000]);
        RentalUnit::create(['code' => 'L-2', 'name' => 'Lensa 50mm #2', 'global_name' => 'Lensa 50mm', 'price_24h' => 50000]);
        $this->actingAs($this->kasir)->post(route('catalog-products.generate'))->assertSessionHasNoErrors();

        $lens = CatalogProduct::where('name', 'Lensa 50mm')->firstOrFail();
        $this->assertFalse($lens->is_published);
        $this->assertSame(2, $lens->units()->count());
    }
}
