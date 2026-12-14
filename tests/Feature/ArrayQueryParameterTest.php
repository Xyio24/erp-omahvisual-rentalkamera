<?php

namespace Tests\Feature;

use App\Http\Middleware\DropArrayQueryParameters;
use App\Http\Middleware\EnsureUserIsActive;
use App\Models\Customer;
use App\Models\Investor;
use App\Models\Period;
use App\Models\Rental;
use App\Models\RentalUnit;
use App\Models\User;
use App\Services\RentalService;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Parameter URL berbentuk array (?q[]=x) dulu membuat banyak halaman error 500. Semua data fiktif. */
class ArrayQueryParameterTest extends TestCase
{
    use RefreshDatabase;

    private Rental $rental;

    private RentalUnit $unit;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->actingAs(User::where('role', 'owner')->first());
        $this->unit = RentalUnit::create(['code' => 'CAM-A1', 'name' => 'Kamera Uji Array', 'group_name' => 'KAMERA', 'price_24h' => 100000]);
        $this->customer = Customer::create(['name' => 'Pelanggan Array', 'phone' => '081200007777']);
        $this->rental = app(RentalService::class)->save(
            ['customer_id' => $this->customer->id, 'pickup_at' => '2026-12-16 09:00', 'due_at' => '2026-12-17 09:00', 'discount' => 0],
            [['rental_unit_id' => $this->unit->id, 'rate_type' => '24h', 'quantity' => 1]],
        );
        // data untuk halaman detail lain dan untuk parameter berupa id (investor, period, account)
        Investor::create(['name' => 'Investor Uji', 'share_percent' => 40]);
        Period::forDate(now());
    }

    /** URL nyata sebuah rute GET: parameter rute diisi record pertama modelnya; null bila datanya belum ada. */
    private function concreteUri(RouteDefinition $route): ?string
    {
        $uri = $route->uri();
        foreach ($route->signatureParameters(['subClass' => Model::class]) as $parameter) {
            $model = $parameter->getType()->getName()::query()->first();
            if ($model === null) {
                return null;
            }
            $uri = str_replace(['{'.$parameter->getName().'}', '{'.Str::snake($parameter->getName()).'}'], (string) $model->getRouteKey(), $uri);
        }

        return str_contains($uri, '{') ? null : $uri;
    }

    /**
     * Semua nama parameter yang dibaca kode dari request (controller, service, view),
     * ditambah parameter Kalender Rental yang dibaca lewat variabel.
     *
     * @return list<string>
     */
    private function parameterNames(): array
    {
        $notInput = ['query', 'request', 'headers', 'cookies', 'server', 'files', 'attributes', 'session', 'user', 'route', 'ip', 'url', 'method', 'path'];
        $names = [];
        foreach (array_merge(File::allFiles(app_path()), File::allFiles(resource_path('views'))) as $file) {
            $src = $file->getContents();
            preg_match_all('/(?:\$request->|request\(\)->)(?:query|input|get|boolean|integer|float|date|string|str|filled|has|enum)\(\s*[\'"]([A-Za-z_]\w*)[\'"]/', $src, $a);
            preg_match_all('/\brequest\(\s*[\'"]([A-Za-z_]\w*)[\'"]/', $src, $b);
            preg_match_all('/\$request->([a-z_]\w*)\b(?!\s*\()/', $src, $c);
            $names = array_merge($names, $a[1], $b[1], $c[1]);
        }
        $names = array_merge($names, ['jenis', 'start', 'days', 'semua']);

        return array_values(array_diff(array_unique($names), $notInput));
    }

    public function test_reported_pages_no_longer_break_and_normal_filters_still_work(): void
    {
        $this->get('/rentals?q[]=x&status[]=booking&date[]=2026-12-16')->assertOk()->assertSee($this->rental->number);
        $this->get('/units?q[]=x&status[]=tersedia&group[]=KAMERA&owner[]=company')->assertOk()->assertSee('Kamera Uji Array');
        $this->get('/customers?q[]=x')->assertOk()->assertSee('Pelanggan Array');
        $this->get('/customers?q[a][b]=x')->assertOk()->assertSee('Pelanggan Array'); // array bertingkat juga

        $this->get('/rentals?q='.$this->rental->number)->assertOk()->assertSee($this->rental->number);
        $this->get('/rentals?q=TidakAda')->assertOk()->assertDontSee($this->rental->number);
        $this->get('/units?q=CAM-A1')->assertOk()->assertSee('Kamera Uji Array');
        $this->get('/units?q=TidakAda')->assertOk()->assertDontSee('Kamera Uji Array');
        $this->get('/customers?q=Array')->assertOk()->assertSee('Pelanggan Array');
        $this->get('/customers?q=TidakAda')->assertOk()->assertDontSee('Pelanggan Array');
    }

    public function test_every_get_page_survives_array_values_for_every_parameter_the_code_reads(): void
    {
        $names = $this->parameterNames();
        foreach (['q', 'status', 'date', 'from', 'to', 'period', 'month', 'account', 'category', 'source', 'group', 'owner', 'segment', 'tier', 'sort', 'code', 'subtotal', 'camera'] as $known) {
            $this->assertContains($known, $names, "pemindai nama parameter tidak menemukan '$known'");
        }
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => in_array('GET', $r->methods(), true) && $r->uri() !== 'up')
            ->map(fn ($r) => $this->concreteUri($r))->filter()->unique()->values();
        $this->assertGreaterThanOrEqual(70, $routes->count(), 'terlalu sedikit halaman yang tersapu');

        $broken = [];
        // dua bentuk nilai: teks biasa, dan id yang memang ada (?period[]=1 dulu menjadi koleksi lalu error 500)
        foreach ([['x'], ['1']] as $value) {
            $query = http_build_query(array_fill_keys($names, $value) + ['zz_lain' => ['a' => ['b' => 'c']]]);
            foreach ($routes as $uri) {
                if ($uri === 'login') {
                    $this->app['auth']->forgetGuards();
                }
                $status = $this->get('/'.ltrim($uri, '/').'?'.$query)->status();
                if ($status >= 500) {
                    $broken[] = "$uri ".json_encode($value)." → $status";
                }
                if ($uri === 'login') {
                    $this->actingAs(User::where('role', 'owner')->first());
                }
            }
        }
        $this->assertSame([], $broken, 'Halaman ini masih error 500 dengan parameter array');
    }

    public function test_both_guards_run_on_every_page(): void
    {
        $web = app(Kernel::class)->getMiddlewareGroups()['web'];
        $this->assertContains(DropArrayQueryParameters::class, $web);
        $this->assertContains(EnsureUserIsActive::class, $web);

        $outside = collect(Route::getRoutes()->getRoutes())
            ->reject(fn ($r) => in_array('web', $r->gatherMiddleware(), true))
            ->map(fn ($r) => $r->uri())->unique()->sort()->values()->all();
        $this->assertSame(['storage/{path}', 'up'], $outside, 'hanya rute bawaan Laravel (file storage & health check) yang di luar grup web');
    }

    public function test_only_array_query_values_are_dropped(): void
    {
        $req = Request::create('/x?q=kamera&n=0&tags[]=1&f[a]=b', 'POST', ['items' => [['id' => 1]], 'returned_at' => ['x']]);
        $res = (new DropArrayQueryParameters)->handle($req, fn () => response('ok'));

        $this->assertSame('ok', $res->getContent());
        $this->assertSame(['q' => 'kamera', 'n' => '0'], $req->query->all());
        $this->assertSame([['id' => 1]], $req->request->all('items'));  // isi form tetap utuh
        $this->assertSame(['x'], $req->input('returned_at'));            // divalidasi oleh controller
        $this->assertNull($req->input('tags'));
        // tautan yang dibangun dari URL ini (fullUrl, fullUrlWithQuery) ikut bersih
        $this->assertSame('n=0&q=kamera', $req->getQueryString());
        $this->assertSame('http://localhost/x?n=0&q=kamera', $req->fullUrl());

        $clean = Request::create('/x?b=2&a=1');
        (new DropArrayQueryParameters)->handle($clean, fn () => response('ok'));
        $this->assertSame('b=2&a=1', $clean->server->get('QUERY_STRING'), 'tanpa array, URL tidak diubah sama sekali');
    }

    public function test_links_built_from_the_current_url_stay_valid(): void
    {
        $this->get('/marketing/crm?q[]=x')->assertOk()->assertSee('href="'.url('/marketing/crm').'?export=1"', false);
        $this->get('/marketing/crm?segment=vip&q[]=x')->assertOk()->assertSee('href="'.url('/marketing/crm').'?segment=vip&amp;export=1"', false);
        $this->get('/marketing/contents?month[]=x')->assertOk()
            ->assertSee('href="'.url('/marketing/contents').'?month=2026-11"', false)
            ->assertSee('href="'.url('/marketing/contents').'?month=2027-01"', false);
    }
}
