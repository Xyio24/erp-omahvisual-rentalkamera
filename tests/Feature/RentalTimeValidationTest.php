<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Rental;
use App\Models\RentalUnit;
use App\Models\User;
use App\Services\RentalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Jam ambil & jam kembali di halaman invoice. Semua data fiktif. "Sekarang" = Selasa 15/12/2026 10:00. */
class RentalTimeValidationTest extends TestCase
{
    use RefreshDatabase;

    private const FUTURE_PICKUP = 'Waktu ambil tidak boleh lebih dari 15 menit setelah sekarang.';

    private const FUTURE_RETURN = 'Waktu kembali tidak boleh lebih dari 15 menit setelah sekarang.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->actingAs(User::create(['name' => 'Kasir Uji', 'email' => 'kasir-jam@x.test', 'password' => 'rahasia123', 'role' => 'kasir']));
    }

    private function booking(string $code = 'CAM-J1'): Rental
    {
        $unit = RentalUnit::create(['code' => $code, 'name' => "Kamera Uji $code", 'price_24h' => 100000]);
        $customer = Customer::create(['name' => "Pelanggan $code", 'phone' => '081200009999']);

        return app(RentalService::class)->save(
            ['customer_id' => $customer->id, 'pickup_at' => '2026-12-15 09:00', 'due_at' => '2026-12-16 09:00', 'discount' => 0],
            [['rental_unit_id' => $unit->id, 'rate_type' => '24h', 'quantity' => 1]],
        );
    }

    private function rented(string $pickedUpAt, string $code = 'CAM-J1'): Rental
    {
        $r = $this->booking($code);
        app(RentalService::class)->pickup($r, $pickedUpAt);

        return $r->fresh('items.unit');
    }

    private function pickup(Rental $r, mixed $at): TestResponse
    {
        return $this->from(route('rentals.show', $r))->post(route('rentals.pickup', $r), ['picked_up_at' => $at]);
    }

    private function giveBack(Rental $r, mixed $at): TestResponse
    {
        return $this->from(route('rentals.show', $r))->post(route('rentals.return', $r), ['returned_at' => $at, 'late_fee' => 0, 'damage_fee' => 0]);
    }

    private function beforePickup(string $pickedUpAt): string
    {
        return "Waktu kembali tidak boleh sebelum waktu ambil ($pickedUpAt).";
    }

    /**
     * Pesan error untuk satu isian dari permintaan terakhir (dibaca seperti TestResponse membacanya).
     *
     * @return list<string>
     */
    private function errorsFor(string $field): array
    {
        $session = app('session.store');
        if (! $session->isStarted()) {
            $session->start();
        }

        return $session->get('errors')?->get($field) ?? [];
    }

    public function test_pickup_more_than_15_minutes_ahead_is_rejected(): void
    {
        $r = $this->booking();
        $this->pickup($r, '2026-12-15T10:16')->assertRedirect(route('rentals.show', $r))
            ->assertSessionHasErrors(['picked_up_at' => self::FUTURE_PICKUP]);
        $this->pickup($r, '2027-12-15T09:00')->assertSessionHasErrors(['picked_up_at' => self::FUTURE_PICKUP]); // salah ketik tahun
        $this->assertSame('booking', $r->fresh()->status);
        $this->assertNull($r->fresh()->picked_up_at);

        $this->pickup($r, '2026-12-15T10:15')->assertSessionHasNoErrors(); // tepat di batas toleransi
        $this->assertSame('disewa', $r->fresh()->status);
        $this->assertSame('2026-12-15 10:15', $r->fresh()->picked_up_at->format('Y-m-d H:i'));
    }

    public function test_pickup_recorded_afterwards_is_fine(): void
    {
        $r = $this->booking();
        $this->pickup($r, '2026-12-14T17:30')->assertSessionHasNoErrors(); // dicatat belakangan
        $this->assertSame('2026-12-14 17:30', $r->fresh()->picked_up_at->format('Y-m-d H:i'));
    }

    public function test_return_before_pickup_is_rejected_with_the_pickup_time(): void
    {
        $r = $this->rented('2026-12-15 09:00');
        $this->giveBack($r, '2026-12-15T08:59')->assertRedirect(route('rentals.show', $r))
            ->assertSessionHasErrors(['returned_at' => $this->beforePickup('15/12/2026 09:00')]);
        $this->giveBack($r, '2026-12-14T09:30')->assertSessionHasErrors(['returned_at' => $this->beforePickup('15/12/2026 09:00')]);
        $this->assertSame('disewa', $r->fresh()->status);
        $this->assertNull($r->fresh()->returned_at);
        $this->assertSame('disewa', $r->items->first()->unit->fresh()->status);

        $this->giveBack($r, '2026-12-15T09:00')->assertSessionHasNoErrors(); // menit yang sama boleh
        $this->assertSame('selesai', $r->fresh()->status);
        $this->assertSame('2026-12-15 09:00', $r->fresh()->returned_at->format('Y-m-d H:i'));
    }

    public function test_pickup_with_seconds_still_allows_a_return_in_the_same_minute(): void
    {
        $r = $this->rented('2026-12-15 09:00:40'); // mis. hasil impor yang menyimpan detik
        $this->giveBack($r, '2026-12-15T09:00')->assertSessionHasNoErrors();
        $this->assertSame('selesai', $r->fresh()->status);
    }

    public function test_return_more_than_15_minutes_ahead_is_rejected(): void
    {
        $r = $this->rented('2026-12-15 09:00');
        $this->giveBack($r, '2026-12-15T10:16')->assertSessionHasErrors(['returned_at' => self::FUTURE_RETURN]);
        $this->giveBack($r, '2027-12-15T10:00')->assertSessionHasErrors(['returned_at' => self::FUTURE_RETURN]);
        $this->assertSame('disewa', $r->fresh()->status);

        $this->giveBack($r, '2026-12-15T10:15')->assertSessionHasNoErrors(); // tepat di batas toleransi
        $this->assertSame('selesai', $r->fresh()->status);
    }

    public function test_cashier_is_never_locked_out_after_an_early_pickup_entry(): void
    {
        // jam ambil diisi 10:10 (masih dalam toleransi), lalu alat sudah kembali pukul 10:02
        $r = $this->booking();
        $this->pickup($r, '2026-12-15T10:10')->assertSessionHasNoErrors();
        Carbon::setTestNow('2026-12-15 10:02:00');
        $this->giveBack($r->fresh(), '2026-12-15T10:02')->assertSessionHasErrors(['returned_at' => $this->beforePickup('15/12/2026 10:10')]);
        // jam yang disebut di pesan selalu bisa disimpan, karena jam ambil tidak pernah > sekarang + 15 menit
        $this->giveBack($r->fresh(), '2026-12-15T10:10')->assertSessionHasNoErrors();
        $this->assertSame('selesai', $r->fresh()->status);
    }

    public function test_legacy_exception_starts_exactly_after_the_15_minute_tolerance(): void
    {
        $atLimit = $this->rented('2026-12-15 09:00');
        $atLimit->update(['picked_up_at' => '2026-12-15 10:15:00']); // tepat di batas: aturan tetap berlaku
        $this->giveBack($atLimit->fresh(), '2026-12-15T10:00')->assertSessionHasErrors(['returned_at' => $this->beforePickup('15/12/2026 10:15')]);
        $this->giveBack($atLimit->fresh(), '2026-12-15T10:15')->assertSessionHasNoErrors();
        $this->assertSame('selesai', $atLimit->fresh()->status);

        $pastLimit = $this->rented('2026-12-15 09:00', 'CAM-J2');
        $pastLimit->update(['picked_up_at' => '2026-12-15 10:16:00']); // lewat batas: data lama, aturan dilepas
        $this->giveBack($pastLimit->fresh(), '2026-12-15T10:00')->assertSessionHasNoErrors();
        $this->assertSame('selesai', $pastLimit->fresh()->status);
    }

    public function test_a_rejected_return_keeps_what_the_cashier_entered(): void
    {
        $r = $this->rented('2026-12-15 09:00');
        $item = $r->items->first();
        $this->followingRedirects()->from(route('rentals.show', $r))->post(route('rentals.return', $r), [
            'returned_at' => '2026-12-15T08:30', 'late_fee' => '7000', 'damage_fee' => '250000',
            'conditions' => [$item->id => 'rusak'], 'has_issue' => '1',
        ])->assertOk()
            ->assertSee($this->beforePickup('15/12/2026 09:00'))
            ->assertSee('name="returned_at" id="returned_at" value="2026-12-15T08:30"', false)
            ->assertSee('<option value="rusak" selected>', false)
            ->assertSee('name="late_fee" id="late_fee" value="7000"', false)
            ->assertSee('name="damage_fee" value="250000"', false)
            ->assertSee('name="has_issue" value="1" checked', false);
        $this->assertSame('disewa', $r->fresh()->status);
        $this->assertSame('disewa', $item->unit->fresh()->status);
    }

    public function test_a_rejected_pickup_keeps_the_typed_time_and_crafted_arrays_do_not_break_the_page(): void
    {
        $b = $this->booking();
        $this->followingRedirects()->from(route('rentals.show', $b))->post(route('rentals.pickup', $b), ['picked_up_at' => '2026-12-15T10:16'])
            ->assertOk()->assertSee(self::FUTURE_PICKUP)->assertSee('name="picked_up_at" value="2026-12-15T10:16"', false);

        $r = $this->rented('2026-12-15 09:00', 'CAM-J2');
        $this->followingRedirects()->from(route('rentals.show', $r))->post(route('rentals.return', $r), [
            'returned_at' => ['x'], 'late_fee' => ['x'], 'damage_fee' => ['x'], 'conditions' => [$r->items->first()->id => ['x']], 'has_issue' => ['x'],
        ])->assertOk()->assertSee('name="damage_fee" value="0"', false)->assertDontSee('value="1" checked', false);
        $this->assertSame('disewa', $r->fresh()->status);
    }

    public function test_old_data_with_a_far_future_pickup_can_still_be_returned(): void
    {
        $r = $this->rented('2026-12-15 09:00');
        $r->update(['picked_up_at' => '2027-12-15 09:00']); // data lama yang tahunnya salah ketik
        $this->giveBack($r->fresh(), '2026-12-15T10:00')->assertSessionHasNoErrors();
        $this->assertSame('selesai', $r->fresh()->status);
    }

    public function test_invalid_or_array_values_give_exactly_one_clear_error(): void
    {
        $r = $this->rented('2026-12-15 09:00');
        foreach (['bukan-tanggal', ['2026-12-15T09:30'], ''] as $bad) {
            $this->giveBack($r, $bad)->assertRedirect(route('rentals.show', $r))->assertSessionHasErrors('returned_at');
            $this->assertCount(1, $this->errorsFor('returned_at'), json_encode($bad));
        }
        $this->assertSame('disewa', $r->fresh()->status);

        $b = $this->booking('CAM-J2');
        foreach (['bukan-tanggal', ['2026-12-15T09:30'], ''] as $bad) {
            $this->pickup($b, $bad)->assertRedirect(route('rentals.show', $b))->assertSessionHasErrors('picked_up_at');
            $this->assertCount(1, $this->errorsFor('picked_up_at'), json_encode($bad));
        }
        $this->assertSame('booking', $b->fresh()->status);
    }
}
