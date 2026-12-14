<?php

namespace App\Services;

use App\Models\Rental;
use App\Models\RentalUnit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Kalender rental per unit (tampilan Gantt harian).
 *
 * Interval pemakaian unit per invoice:
 *  - booking : [jadwal ambil, jadwal kembali]
 *  - disewa  : [waktu diambil, jadwal kembali] — bila telat, diperpanjang sampai sekarang (unit belum kembali)
 *  - selesai : [waktu diambil, waktu dikembalikan]
 *  - batal   : tidak ditampilkan
 *
 * Bentrok = dua invoice berstatus booking/disewa pada unit yang sama yang JAM-nya benar-benar
 * tumpang tindih (aturan yang sama dengan RentalService::conflicts). Beruntun di hari yang sama
 * (mis. kembali 10:00, diambil lagi 12:00) bukan bentrok.
 */
class RentalCalendarService
{
    public const SPANS = [7, 14, 30];

    public const DEFAULT_SPAN = 14;

    private const ACTIVE = ['booking', 'disewa'];

    /**
     * @param  array{jenis?: ?string, q?: ?string, semua?: bool}  $filters
     */
    public function build(Carbon $start, int $days = self::DEFAULT_SPAN, array $filters = []): array
    {
        $start = $start->copy()->startOfDay();
        $days = in_array($days, self::SPANS, true) ? $days : self::DEFAULT_SPAN;
        $end = $start->copy()->addDays($days);
        $now = now();
        $dayList = array_map(fn ($i) => $start->copy()->addDays($i), range(0, $days - 1));

        $jenis = trim((string) ($filters['jenis'] ?? ''));
        $q = Str::lower(trim((string) ($filters['q'] ?? '')));
        $unitMatches = fn (RentalUnit $u) => ($jenis === '' || (string) $u->group_name === $jenis)
            && ($q === '' || str_contains(Str::lower((string) $u->code.' '.$u->name), $q));

        // Kandidat: semua invoice non-batal yang mungkin menyentuh jendela; disaring pasti di bawah.
        $rentals = Rental::with(['customer', 'items.unit'])
            ->where('status', '!=', 'batal')
            ->where(fn ($w) => $w->where('pickup_at', '<', $end)->orWhere('picked_up_at', '<', $end))
            ->where(fn ($w) => $w->where('due_at', '>', $start)->orWhere('returned_at', '>', $start)->orWhere('status', 'disewa'))
            ->orderBy('pickup_at')->orderBy('id')
            ->get();

        $byUnit = [];   // unit_id => list entri
        $units = [];    // unit_id => RentalUnit
        $shownRentals = [];
        foreach ($rentals as $r) {
            [$from, $to] = $this->interval($r, $now);
            if ($from->gte($end) || $to->lte($start)) {
                continue;
            }
            $si = $from->lt($start) ? 0 : $this->dayIndex($start, $from);
            $ei = min($days - 1, $this->dayIndex($start, $to->copy()->subSecond()));
            $seen = [];
            foreach ($r->items as $item) {
                $unit = $item->unit;
                if (! $unit || isset($seen[$unit->id]) || ! $unitMatches($unit)) {
                    continue;
                }
                $seen[$unit->id] = true;
                $units[$unit->id] = $unit;
                $shownRentals[$r->id] = $r;
                $byUnit[$unit->id][] = [
                    'rental' => $r, 'from' => $from, 'to' => $to, 'si' => $si, 'span' => $ei - $si + 1,
                    'clip_start' => $from->lt($start), 'clip_end' => $to->gt($end),
                    'overdue' => $r->isOverdue(),
                    'late_pickup' => $r->status === 'booking' && $r->pickup_at->lt($now),
                    'clash_with' => [],
                ];
            }
        }

        if (! empty($filters['semua'])) {
            RentalUnit::where('is_active', true)->get()
                ->filter($unitMatches)
                ->each(function (RentalUnit $u) use (&$units) {
                    $units[$u->id] ??= $u;
                });
        }

        // Bentrok per unit: pasangan booking/disewa dengan jam tumpang tindih
        $clashes = [];
        foreach ($byUnit as $unitId => &$entries) {
            $n = count($entries);
            for ($a = 0; $a < $n; $a++) {
                for ($b = $a + 1; $b < $n; $b++) {
                    $x = &$entries[$a];
                    $y = &$entries[$b];
                    if (! in_array($x['rental']->status, self::ACTIVE, true) || ! in_array($y['rental']->status, self::ACTIVE, true)) {
                        unset($x, $y);

                        continue;
                    }
                    if ($x['from']->lt($y['to']) && $y['from']->lt($x['to'])) {
                        $x['clash_with'][] = $y['rental']->number;
                        $y['clash_with'][] = $x['rental']->number;
                        $clashes[] = [
                            'unit' => $units[$unitId], 'a' => $x['rental'], 'b' => $y['rental'],
                            'from' => $x['from']->max($y['from']), 'to' => $x['to']->min($y['to']),
                        ];
                    }
                    unset($x, $y);
                }
            }
        }
        unset($entries);

        // Lajur (baris) per unit: invoice yang harinya bersinggungan ditaruh di lajur berbeda
        $rows = [];
        foreach ($units as $unitId => $unit) {
            $entries = $byUnit[$unitId] ?? [];
            usort($entries, fn ($a, $b) => [$a['si'], $a['from']->timestamp, $a['rental']->id] <=> [$b['si'], $b['from']->timestamp, $b['rental']->id]);
            $lanes = [];
            $laneEnd = [];
            foreach ($entries as $e) {
                $placed = false;
                foreach ($laneEnd as $li => $lastEi) {
                    if ($lastEi < $e['si']) {
                        $lanes[$li][$e['si']] = $e;
                        $laneEnd[$li] = $e['si'] + $e['span'] - 1;
                        $placed = true;
                        break;
                    }
                }
                if (! $placed) {
                    $lanes[] = [$e['si'] => $e];
                    $laneEnd[] = $e['si'] + $e['span'] - 1;
                }
            }
            $rows[] = [
                'unit' => $unit,
                'lanes' => $lanes ?: [[]],
                'clash' => collect($entries)->contains(fn ($e) => $e['clash_with']),
                'busy' => (bool) $entries,
            ];
        }
        usort($rows, fn ($a, $b) => [(string) $a['unit']->group_name, (string) $a['unit']->code, $a['unit']->name]
            <=> [(string) $b['unit']->group_name, (string) $b['unit']->code, $b['unit']->name]);

        // Jumlah ambil & kembali per hari (aktual bila sudah terjadi, jadwal bila belum)
        $dayStats = array_fill(0, $days, ['pickups' => 0, 'returns' => 0]);
        foreach ($shownRentals as $r) {
            $pick = $r->status === 'booking' ? $r->pickup_at : ($r->picked_up_at ?? $r->pickup_at);
            $back = $r->status === 'selesai' ? ($r->returned_at ?? $r->due_at) : $r->due_at;
            if ($pick->gte($start) && $pick->lt($end)) {
                $dayStats[$this->dayIndex($start, $pick)]['pickups']++;
            }
            if ($back->gte($start) && $back->lt($end)) {
                $dayStats[$this->dayIndex($start, $back)]['returns']++;
            }
        }

        $today = $now->copy()->startOfDay();

        return [
            'start' => $start, 'end' => $end, 'days' => $dayList, 'day_count' => $days,
            'rows' => $rows, 'clashes' => $clashes, 'day_stats' => $dayStats,
            'groups' => RentalUnit::whereNotNull('group_name')->where('group_name', '!=', '')->distinct()->orderBy('group_name')->pluck('group_name')->all(),
            'summary' => [
                'units' => count($rows),
                'busy_units' => count(array_filter($rows, fn ($r) => $r['busy'])),
                'rentals' => count($shownRentals),
                'clashes' => count($clashes),
                // ringkasan operasional hari ini (tidak tergantung jendela/filter)
                'pickup_today' => Rental::where('status', 'booking')->where('pickup_at', '>=', $today)->where('pickup_at', '<', $today->copy()->addDay())->count(),
                'return_today' => Rental::where('status', 'disewa')->where('due_at', '>=', $today)->where('due_at', '<', $today->copy()->addDay())->count(),
                'overdue' => Rental::where('status', 'disewa')->where('due_at', '<', $now)->count(),
                'late_pickup' => Rental::where('status', 'booking')->where('pickup_at', '<', $now)->count(),
            ],
        ];
    }

    /** @return array{0: Carbon, 1: Carbon} */
    public function interval(Rental $r, ?Carbon $now = null): array
    {
        $now ??= now();
        $from = $r->status === 'booking' ? $r->pickup_at : ($r->picked_up_at ?? $r->pickup_at);
        $to = match ($r->status) {
            'disewa' => $r->due_at->lt($now) ? $now : $r->due_at,
            'selesai' => $r->returned_at ?? $r->due_at,
            default => $r->due_at,
        };
        $from = $from->copy();
        $to = $to->copy();
        if ($to->lte($from)) {
            $to = $from->copy()->addMinute(); // data janggal: tetap tampil minimal di hari ambil
        }

        return [$from, $to];
    }

    /** Indeks hari (0 = hari pertama jendela). Zona waktu Asia/Jakarta tanpa DST, jadi 1 hari = 86.400 detik. */
    private function dayIndex(Carbon $start, Carbon $at): int
    {
        return intdiv($at->copy()->startOfDay()->timestamp - $start->timestamp, 86400);
    }
}
