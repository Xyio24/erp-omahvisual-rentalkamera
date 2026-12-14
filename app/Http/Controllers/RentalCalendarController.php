<?php

namespace App\Http\Controllers;

use App\Services\RentalCalendarService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Kalender Rental: jadwal pemakaian per unit (Rental & Kasir). */
class RentalCalendarController extends Controller
{
    public function __invoke(Request $request, RentalCalendarService $calendar)
    {
        // Parameter URL yang tidak valid diabaikan (kembali ke bawaan), bukan error.
        $startParam = (string) $request->query('start', '');
        $start = $this->validDate($startParam) ? Carbon::createFromFormat('!Y-m-d', $startParam) : today();
        $days = (int) $request->query('days', RentalCalendarService::DEFAULT_SPAN);
        $days = in_array($days, RentalCalendarService::SPANS, true) ? $days : RentalCalendarService::DEFAULT_SPAN;
        $filters = [
            'jenis' => mb_substr(trim((string) $request->query('jenis', '')), 0, 100),
            'q' => mb_substr(trim((string) $request->query('q', '')), 0, 100),
            'semua' => $request->boolean('semua'),
        ];

        $cal = $calendar->build($start, $days, $filters);
        $query = array_filter(['days' => $days === RentalCalendarService::DEFAULT_SPAN ? null : $days,
            'jenis' => $filters['jenis'] ?: null, 'q' => $filters['q'] ?: null, 'semua' => $filters['semua'] ? 1 : null]);

        return view('rentals.calendar', [
            'title' => 'Kalender Rental', 'cal' => $cal, 'filters' => $filters, 'days' => $days, 'query' => $query,
        ]);
    }

    private function validDate(string $v): bool
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && (int) $m[1] >= 2000 && (int) $m[1] <= 2100;
    }
}
