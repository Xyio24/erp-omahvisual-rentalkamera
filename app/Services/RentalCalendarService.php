<?php

namespace App\Services;

use App\Models\Rental;
use App\Models\RentalUnit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Kalender rental per unit (tampilan Gantt harian).
 *
 * Interval pemakaian unit per invoice:
 *  - booking : [jadwal ambil, jadwal kembali]
 *  - disewa  : [waktu diambil, jadwal kembali] — bila telat, diperpanjang sampai sekarang (unit belum kembali)
 *  - selesai : [waktu diambil, waktu dikembalikan]
 *  - batal   : tidak ditampilkan
 * Jam kembali yang tidak lebih besar dari jam ambil (data janggal) dipaksa 1 menit dan ditandai "cek jadwal".
 *
 * Bentrok = dua invoice berstatus booking/disewa pada unit yang sama yang JAM-nya benar-benar
 * tumpang tindih (aturan yang sama dengan RentalService::conflicts). Beruntun di hari yang sama
 * (mis. kembali 10:00, diambil lagi 12:00) atau bersinggungan tepat (kembali 09:00, ambil 09:00) bukan bentrok.
 *
 * Angka ↑ambil / ↓kembali per hari: kejadian yang sudah terjadi dihitung pada waktu aktualnya; yang belum
 * terjadi dihitung pada jadwalnya hanya bila jadwal itu hari ini atau nanti. Jadwal yang sudah lewat tetapi
 * belum terjadi tidak dihitung di sini; jumlahnya tampil di kartu "Telat kembali" / "Lewat jadwal ambil".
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
        $today = $now->copy()->startOfDay();
        $dayList = array_map(fn ($i) => $start->copy()->addDays($i), range(0, $days - 1));

        // Jenis dibandingkan tanpa beda huruf besar/kecil (sama seperti collation MySQL di halaman Unit).
        $jenis = Str::lower(trim((string) ($filters['jenis'] ?? '')));
        $q = Str::lower(trim((string) ($filters['q'] ?? '')));
        $unitMatches = fn (RentalUnit $u) => ($jenis === '' || Str::lower(trim((string) $u->group_name)) === $jenis)
            && ($q === '' || str_contains(Str::lower($u->code.' '.$u->name), $q));

        // Kandidat (superset, disaring pasti di bawah): invoice non-batal yang bar-nya menyentuh jendela
        // atau yang punya kejadian ambil/kembali di dalam jendela. Interval janggal dipaksa from + 1 menit,
        // jadi syarat "to > start" untuk data itu setara dengan "from > start - 1 menit".
        $edge = $start->copy()->subMinute();
        $rentals = Rental::with(['customer', 'items.unit'])
            ->where('status', '!=', 'batal')
            ->where(fn ($w) => $w->where('pickup_at', '<', $end)->orWhere('picked_up_at', '<', $end)
                ->orWhere('due_at', '<', $end)->orWhere('returned_at', '<', $end))
            ->where(fn ($w) => $w->where('due_at', '>=', $start)->orWhere('returned_at', '>=', $start)
                ->orWhere('status', 'disewa')
                ->orWhere('pickup_at', '>', $edge)->orWhere('picked_up_at', '>', $edge))
            ->orderBy('pickup_at')->orderBy('id')
            ->get();

        $byUnit = [];       // unit_id => list entri
        $units = [];        // unit_id => RentalUnit
        $shown = [];        // rental_id => true (punya bar di jendela)
        $statRentals = [];  // invoice dengan unit yang cocok filter (untuk angka per hari)
        foreach ($rentals as $r) {
            $matched = [];
            foreach ($r->items as $item) {
                if ($item->unit && $unitMatches($item->unit)) {
                    $matched[$item->unit->id] = $item->unit; // unit yang sama dua kali di satu invoice = satu bar
                }
            }
            if (! $matched) {
                continue;
            }
            $statRentals[] = $r;

            [$from, $to, $badTimes] = $this->span($r, $now);
            if ($from->gte($end) || $to->lte($start)) {
                continue;
            }
            $si = $from->lt($start) ? 0 : $this->dayIndex($start, $from);
            // hari terakhir yang terpakai (akhir eksklusif, presisi mikrodetik); minimal = hari mulai, jadi span >= 1
            $ei = max($si, min($days - 1, $this->dayIndex($start, $to->copy()->subMicrosecond())));
            $overdue = $r->status === 'disewa' && $r->due_at->lt($now);
            $shown[$r->id] = true;
            foreach ($matched as $unitId => $unit) {
                $units[$unitId] = $unit;
                $byUnit[$unitId][] = [
                    'rental' => $r, 'from' => $from, 'to' => $to, 'si' => $si, 'span' => $ei - $si + 1,
                    'clip_start' => $from->lt($start), 'clip_end' => $to->gt($end),
                    'overdue' => $overdue,
                    'late_pickup' => $r->status === 'booking' && $r->pickup_at->lt($now),
                    'bad_times' => $badTimes,
                    'clash_with' => [],
                ];
            }
        }

        $activeMatching = null; // dimuat sekali, hanya bila perlu
        $loadActiveMatching = function () use (&$activeMatching, $unitMatches): Collection {
            return $activeMatching ??= RentalUnit::where('is_active', true)->get()->filter($unitMatches)->values();
        };
        if (! empty($filters['semua'])) {
            foreach ($loadActiveMatching() as $u) {
                $units[$u->id] ??= $u;
            }
        }

        // Bentrok per unit: pasangan booking/disewa dengan jam tumpang tindih
        $clashes = [];
        foreach ($byUnit as $unitId => &$entries) {
            $n = count($entries);
            for ($a = 0; $a < $n; $a++) {
                for ($b = $a + 1; $b < $n; $b++) {
                    $x = &$entries[$a];
                    $y = &$entries[$b];
                    if (in_array($x['rental']->status, self::ACTIVE, true) && in_array($y['rental']->status, self::ACTIVE, true)
                        && $x['from']->lt($y['to']) && $y['from']->lt($x['to'])) {
                        $x['clash_with'][] = $y['rental']->number;
                        $y['clash_with'][] = $x['rental']->number;
                        $clashes[] = [
                            'unit' => $units[$unitId], 'a' => $x['rental'], 'b' => $y['rental'],
                            'from' => $x['from']->max($y['from'])->copy(), 'to' => $x['to']->min($y['to'])->copy(),
                            // ujung = "sekarang" dari sewa telat: bentrok masih berlangsung sampai unit kembali
                            'open_end' => ($x['overdue'] && $x['to']->lte($y['to'])) || ($y['overdue'] && $y['to']->lte($x['to'])),
                            'bad_times' => $x['bad_times'] || $y['bad_times'],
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
        $sortKey = fn (array $row) => [Str::lower(trim((string) $row['unit']->group_name)), (string) $row['unit']->code, (string) $row['unit']->name];
        usort($rows, fn ($a, $b) => $sortKey($a) <=> $sortKey($b));

        // Jumlah ambil & kembali per hari (aturan: lihat komentar kelas)
        $dayStats = array_fill(0, $days, ['pickups' => 0, 'returns' => 0]);
        $count = function (?Carbon $at, string $key) use (&$dayStats, $start, $end) {
            if ($at && $at->gte($start) && $at->lt($end)) {
                $dayStats[$this->dayIndex($start, $at)][$key]++;
            }
        };
        foreach ($statRentals as $r) {
            $count($r->status === 'booking'
                ? ($r->pickup_at->gte($today) ? $r->pickup_at : null)
                : ($r->picked_up_at ?? $r->pickup_at), 'pickups');
            $count($r->status === 'selesai'
                ? ($r->returned_at ?? $r->due_at)
                : ($r->due_at->gte($today) ? $r->due_at : null), 'returns');
        }

        return [
            'start' => $start, 'end' => $end, 'days' => $dayList, 'day_count' => $days,
            'rows' => $rows, 'clashes' => $clashes, 'day_stats' => $dayStats,
            'groups' => RentalUnit::whereNotNull('group_name')->where('group_name', '!=', '')->distinct()->orderBy('group_name')->pluck('group_name')
                ->map(fn ($g) => trim((string) $g))->filter(fn ($g) => $g !== '')
                ->unique(fn ($g) => Str::lower($g))->values()->all(),
            // untuk pesan kosong: berapa unit aktif yang cocok dengan jenis/pencarian (terlepas dari ada sewa atau tidak)
            'matching_units' => $rows ? null : $loadActiveMatching()->count(),
            'summary' => [
                'units' => count($rows),
                'busy_units' => count(array_filter($rows, fn ($r) => $r['busy'])),
                'rentals' => count($shown),
                'clashes' => count($clashes),
                // ringkasan operasional hari ini, dihitung per invoice untuk semua unit (tidak tergantung jendela/filter)
                'pickup_today' => Rental::where('status', 'booking')->where('pickup_at', '>=', $today)->where('pickup_at', '<', $today->copy()->addDay())->count(),
                'return_today' => Rental::where('status', 'disewa')->where('due_at', '>=', $today)->where('due_at', '<', $today->copy()->addDay())->count(),
                'overdue' => Rental::where('status', 'disewa')->where('due_at', '<', $now)->count(),
                'late_pickup' => Rental::where('status', 'booking')->where('pickup_at', '<', $now)->count(),
            ],
        ];
    }

    /** @return array{0: Carbon, 1: Carbon} [mulai, selesai] pemakaian unit oleh invoice */
    public function interval(Rental $r, ?Carbon $now = null): array
    {
        [$from, $to] = $this->span($r, $now ?? now());

        return [$from, $to];
    }

    /** @return array{0: Carbon, 1: Carbon, 2: bool} [mulai, selesai, jadwal janggal (selesai <= mulai)] */
    private function span(Rental $r, Carbon $now): array
    {
        $from = $r->status === 'booking' ? $r->pickup_at : ($r->picked_up_at ?? $r->pickup_at);
        $to = match ($r->status) {
            'disewa' => $r->due_at->lt($now) ? $now : $r->due_at,
            'selesai' => $r->returned_at ?? $r->due_at,
            default => $r->due_at,
        };
        $from = $from->copy();
        $to = $to->copy();
        $bad = $to->lte($from);
        if ($bad) {
            $to = $from->copy()->addMinute(); // data janggal: tetap tampil minimal di hari ambil
        }

        return [$from, $to, $bad];
    }

    /** Indeks hari (0 = hari pertama jendela). Zona waktu Asia/Jakarta tanpa DST, jadi 1 hari = 86.400 detik. */
    private function dayIndex(Carbon $start, Carbon $at): int
    {
        return intdiv($at->copy()->startOfDay()->timestamp - $start->timestamp, 86400);
    }
}
