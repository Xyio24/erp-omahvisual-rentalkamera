<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureUserIsActive;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/** Pengguna yang dinonaktifkan owner langsung keluar dari semua halaman. Semua data fiktif. */
class InactiveUserTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function user(string $role, bool $active = true): User
    {
        return User::create(['name' => "Uji $role", 'email' => "$role-status@x.test", 'password' => 'rahasia123', 'role' => $role, 'is_active' => $active]);
    }

    /** Permintaan berikutnya dimulai seperti browser baru: tanpa session, pengguna dibaca ulang dari database. */
    private function freshBrowser(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
    }

    public function test_active_users_keep_working(): void
    {
        $kasir = $this->user('kasir');
        $this->actingAs($kasir)->get(route('dashboard'))->assertOk();
        $this->get(route('rentals.index'))->assertOk();
        $this->get(route('ga-requests.index'))->assertOk();
        $this->assertAuthenticatedAs($kasir);
    }

    public function test_user_deactivated_mid_session_is_logged_out_on_the_next_page(): void
    {
        $kasir = $this->user('kasir');
        $this->actingAs($kasir)->get(route('rentals.index'))->assertOk();

        $kasir->update(['is_active' => false]); // owner menonaktifkan lewat menu Pengguna

        // termasuk halaman yang tidak dibatasi peran (Dashboard); halaman login lalu menjelaskan sebabnya, sekali saja
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get(route('login'))->assertOk()->assertSee('<title>Masuk', false)->assertSee(EnsureUserIsActive::MESSAGE);
        $this->get(route('login'))->assertOk()->assertDontSee(EnsureUserIsActive::MESSAGE);
        $this->get(route('ga-requests.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_pages_without_role_checks_are_closed_too(): void
    {
        foreach (['ga', 'pic', 'marketing', 'akuntan'] as $role) {
            $u = $this->user($role, active: false);
            $this->actingAs($u)->get(route('ga-requests.index'))->assertRedirect(route('login'))
                ->assertSessionHas(EnsureUserIsActive::SESSION_FLAG, true);
            $this->assertGuest();
        }
    }

    public function test_an_inactive_owner_is_logged_out_too(): void
    {
        $owner = User::create(['name' => 'Owner Kedua', 'email' => 'owner2@x.test', 'password' => 'rahasia123', 'role' => 'owner', 'is_active' => false]);
        $this->actingAs($owner)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_login_page_and_logout_also_end_an_inactive_session(): void
    {
        $this->actingAs($this->user('kasir', active: false))->get(route('login'))->assertRedirect(route('login'));
        $this->assertGuest();

        $this->actingAs($this->user('akuntan', active: false))->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_remember_me_cookie_alone_cannot_bring_a_deactivated_user_back(): void
    {
        $kasir = $this->user('kasir');
        $login = $this->post('/login', ['email' => $kasir->email, 'password' => 'rahasia123', 'remember' => '1'])->assertRedirect(route('dashboard'));
        $cookie = Auth::guard()->getRecallerName();
        $value = $login->getCookie($cookie)?->getValue();
        $this->assertNotEmpty($value);
        $token = $kasir->fresh()->remember_token;

        // kontrol: selama aktif, cookie "Ingat saya" saja cukup untuk masuk
        $this->freshBrowser();
        $this->withCookie($cookie, $value)->get(route('dashboard'))->assertOk();
        $this->assertAuthenticatedAs($kasir);

        $kasir->update(['is_active' => false]);
        $this->freshBrowser();
        $this->withCookie($cookie, $value)->get(route('dashboard'))->assertRedirect(route('login'))->assertCookieExpired($cookie);
        $this->assertGuest();
        $this->assertNotSame($token, $kasir->fresh()->remember_token, 'token ingat-saya harus diganti');

        // diaktifkan lagi pun, cookie lama tetap tidak berlaku
        $kasir->update(['is_active' => true]);
        $this->freshBrowser();
        $this->withCookie($cookie, $value)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_deactivated_user_cannot_log_in_again(): void
    {
        $kasir = $this->user('kasir', active: false);
        $this->from('/login')->post('/login', ['email' => $kasir->email, 'password' => 'rahasia123'])
            ->assertRedirect('/login')->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_background_request_first_gets_401_and_the_login_page_still_explains_why(): void
    {
        $kasir = $this->user('kasir');
        $this->actingAs($kasir)->get(route('rentals.create'))->assertOk();
        $kasir->update(['is_active' => false]);

        // pencarian unit di form invoice berjalan lebih dulu daripada pindah halaman
        $this->getJson(route('api.units.search', ['q' => 'x']))
            ->assertUnauthorized()->assertJson(['message' => EnsureUserIsActive::MESSAGE]);
        $this->assertGuest();
        $this->get(route('rentals.create'))->assertRedirect(route('login')); // dialihkan middleware auth biasa
        $this->get(route('login'))->assertOk()->assertSee(EnsureUserIsActive::MESSAGE);
    }
}
