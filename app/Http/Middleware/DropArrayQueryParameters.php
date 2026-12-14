<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\Response;

/**
 * Semua filter & pencarian di aplikasi ini memakai parameter URL bernilai tunggal (?q=..., ?status=...).
 * Parameter berbentuk array (?q[]=x atau ?q[a]=x) tidak pernah dibuat oleh form mana pun, tetapi dulu
 * memicu error 500 di banyak halaman (mis. Invoice Sewa, Unit, Customer). Middleware ini membuangnya
 * sehingga halaman tampil seolah filter itu kosong. Isi form (POST) tidak disentuh.
 *
 * QUERY_STRING ikut ditulis ulang, karena fullUrl()/fullUrlWithQuery() (tautan Ekspor CSV, navigasi bulan)
 * membacanya langsung; tanpa itu tautan yang dibuat dari URL tadi bisa rusak.
 *
 * Bila kelak ada filter multi-pilih yang memang memakai array, tambahkan namanya ke $allowed.
 */
class DropArrayQueryParameters
{
    /** @var list<string> */
    protected array $allowed = [];

    public function handle(Request $request, Closure $next): Response
    {
        $dropped = false;
        foreach ($request->query->all() as $key => $value) {
            if (is_array($value) && ! in_array((string) $key, $this->allowed, true)) {
                $request->query->remove((string) $key);
                $dropped = true;
            }
        }

        if ($dropped) {
            $request->server->set('QUERY_STRING', Arr::query($request->query->all()));
        }

        return $next($request);
    }
}
