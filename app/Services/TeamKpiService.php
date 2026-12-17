<?php

namespace App\Services;

use App\Models\CsLead;
use App\Models\CustomerInteraction;
use App\Models\KpiTarget;
use App\Models\Rental;
use App\Models\RentalHandover;
use App\Models\RentalHandoverItem;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Monitoring Tim: KPI CS & Gudang (VERSI UJI).
 *
 * Prinsip:
 *  - Atribusi ke pelaksana tercatat (confirmed_by, first_response_by, handled_by, performed_by),
 *    BUKAN pembuat invoice / pengimpor (rentals.user_id, created_by).
 *  - Tanpa PIC = "Belum teratribusi". Sumber data tidak ada = N/A (null), bukan nol.
 *  - Setiap angka membawa pembilang, pembagi, ukuran sampel dan sumbernya.
 *  - Selisih & kerusakan dilaporkan terpisah, tidak masuk skor.
 *  - Skor total hanya bila semua komponen inti punya data & sampel cukup. Bukan dasar sanksi/penggajian otomatis.
 */
class TeamKpiService
{
    public const TEAMS = ['cs' => 'CS', 'gudang' => 'Gudang'];

    /** metric => [label, jenis (count|rate), komponen skor] */
    public const METRICS = [
        'cs' => [
            'customers' => ['Pelanggan unik ditangani', 'count', 'volume'],
            'bookings' => ['Booking terkonfirmasi', 'count', 'volume'],
            'sla' => ['Respons pertama ≤ SLA (jam kerja)', 'rate', 'sla'],
            'conversion' => ['Konversi prospek', 'rate', 'conversion'],
        ],
        'gudang' => [
            'units' => ['Unit fisik diserah-terimakan', 'count', 'volume'],
            'ontime' => ['Ketepatan waktu serah-terima', 'rate', 'ontime'],
            'checklist' => ['Checklist lengkap', 'rate', 'checklist'],
        ],
    ];

    public const COMPONENTS = [
        'cs' => ['volume' => 'Volume', 'sla' => 'SLA respons', 'conversion' => 'Konversi'],
        'gudang' => ['volume' => 'Volume', 'ontime' => 'Ketepatan waktu', 'checklist' => 'Checklist'],
    ];

    public const DEFAULT_WEIGHTS = [
        'cs' => ['volume' => 40, 'sla' => 30, 'conversion' => 30],
        'gudang' => ['volume' => 40, 'ontime' => 30, 'checklist' => 30],
    ];

    public const DEFAULT_SETTINGS = [
        'kpi.sla_minutes' => 15, 'kpi.work_start' => '09:00', 'kpi.work_end' => '21:00', 'kpi.work_days' => '1,2,3,4,5,6,7',
        'kpi.min_sample' => 5, 'kpi.ontime_tolerance' => 30,
    ];

    /** Peran yang otomatis tampil sebagai petugas (walau belum ada aktivitas). Petugas lain tetap muncul bila punya aktivitas tercatat. */
    public const TEAM_ROLES = ['cs' => ['cs'], 'gudang' => ['gudang']];

    public function settings(): array
    {
        $s = [];
        foreach (self::DEFAULT_SETTINGS as $k => $d) {
            $s[substr($k, 4)] = Setting::get($k, $d);
        }
        $s['sla_minutes'] = (int) $s['sla_minutes'];
        $s['min_sample'] = max(1, (int) $s['min_sample']);
        $s['ontime_tolerance'] = (int) $s['ontime_tolerance'];
        $s['work_days'] = array_map('intval', array_filter(explode(',', (string) $s['work_days'])));
        $s['weights'] = [];
        foreach (self::DEFAULT_WEIGHTS as $team => $ws) {
            foreach ($ws as $c => $d) {
                $s['weights'][$team][$c] = (float) Setting::get("kpi.weight.$team.$c", $d);
            }
        }

        return $s;
    }

    /** Menit jam kerja antara dua waktu (jam/hari kerja dari pengaturan). */
    public function businessMinutes(Carbon $start, Carbon $end, ?array $settings = null): int
    {
        $s = $settings ?? $this->settings();
        if ($end->lte($start)) {
            return 0;
        }
        $minutes = 0;
        for ($day = $start->copy()->startOfDay(); $day->lte($end); $day->addDay()) {
            if (! in_array($day->dayOfWeekIso, $s['work_days'], true)) {
                continue;
            }
            $open = $day->copy()->setTimeFromTimeString($s['work_start']);
            $close = $day->copy()->setTimeFromTimeString($s['work_end']);
            $a = $start->gt($open) ? $start : $open;
            $b = $end->lt($close) ? $end : $close;
            if ($b->gt($a)) {
                $minutes += (int) floor($a->diffInSeconds($b) / 60);
            }
        }

        return $minutes;
    }

    /**
     * @return array{from:Carbon,to:Carbon,settings:array,cs:array,gudang:array,issues:Collection,quality:array}
     */
    public function report(Carbon $from, Carbon $to, ?int $userId = null): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();
        $s = $this->settings();
        $days = (int) $from->diffInDays($to->copy()->addSecond()) ?: 1;

        $cs = $this->csData($from, $to, $s);
        $gd = $this->gudangData($from, $to, $s);

        $result = ['from' => $from, 'to' => $to, 'days' => $days, 'settings' => $s];
        foreach (['cs' => $cs, 'gudang' => $gd] as $team => $data) {
            $userIds = collect($data['users'])->merge(
                User::where('is_active', true)->whereIn('role', self::TEAM_ROLES[$team])->pluck('id')
            )->unique()->filter();
            if ($userId) {
                $userIds = $userIds->filter(fn ($id) => $id === $userId)->whenEmpty(fn () => collect([$userId]));
            }
            $names = User::whereIn('id', $userIds)->pluck('name', 'id');
            $rows = $userIds->sortBy(fn ($id) => $names[$id] ?? '')->mapWithKeys(fn ($id) => [$id => $this->scoreRow(
                $team, $data['metric']($id), $this->targets($team, $id, $days), $s
            ) + ['name' => $names[$id] ?? "#$id"]]);

            $result[$team] = [
                'rows' => $rows,
                'team' => $this->scoreRow($team, $data['metric'](null), $this->targets($team, null, $days, true, $userIds->count()), $s) + ['name' => 'Total tim'],
                'unattributed' => $data['unattributed'],
            ];
        }
        $result['issues'] = $gd['issues']->when($userId, fn ($c) => $c->where('performed_by', $userId))->values();
        $result['quality'] = $cs['quality'] + $gd['quality'];

        return $result;
    }

    /** Tren per minggu (atau per bulan bila rentang > 92 hari) untuk tim atau satu petugas. */
    public function trend(Carbon $from, Carbon $to, ?int $userId = null): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();
        $monthly = $from->diffInDays($to) > 92;
        $buckets = [];
        $cursor = $from->copy();
        while ($cursor->lte($to)) {
            $end = ($monthly ? $cursor->copy()->endOfMonth() : $cursor->copy()->endOfWeek(Carbon::SUNDAY))->min($to);
            $buckets[] = [$cursor->copy(), $end->copy()->endOfDay()];
            $cursor = $end->copy()->addDay()->startOfDay();
        }
        $s = $this->settings();
        $out = [];
        foreach ($buckets as [$a, $b]) {
            $days = (int) $a->diffInDays($b->copy()->addSecond()) ?: 1;
            $cs = $this->csData($a, $b, $s)['metric']($userId);
            $gd = $this->gudangData($a, $b, $s)['metric']($userId);
            $out[] = [
                'label' => $monthly ? $a->translatedFormat('M y') : $a->format('d/m').'–'.$b->format('d/m'),
                'cs' => $cs, 'gudang' => $gd,
                'targets' => [
                    'cs' => $this->targets('cs', $userId, $days, $userId === null),
                    'gudang' => $this->targets('gudang', $userId, $days, $userId === null),
                ],
            ];
        }

        return $out;
    }

    // ------------------------------------------------------------------ CS

    private function csData(Carbon $from, Carbon $to, array $s): array
    {
        // 1) Pelanggan unik dari interaksi tercatat (hanya id customer & PIC; catatan tidak dibaca).
        $inter = CustomerInteraction::query()->whereBetween('interacted_at', [$from, $to])->get(['customer_id', 'user_id']);
        $hasInteractions = CustomerInteraction::exists();

        // 2) Booking terkonfirmasi (atribusi confirmed_by). Batal tidak dihitung.
        $confirmed = Rental::query()->whereNotNull('confirmed_at')->whereBetween('confirmed_at', [$from, $to])
            ->get(['id', 'number', 'status', 'confirmed_by', 'confirmed_at']);
        $hasConfirmLog = Rental::whereNotNull('confirmed_at')->exists();
        $validBookings = $confirmed->where('status', '!=', 'batal');
        // Historis tanpa PIC konfirmasi: rental (bukan batal) dibuat di rentang ini, tanpa confirmed_by.
        $legacyBookings = Rental::query()->whereNull('confirmed_by')->where('status', '!=', 'batal')
            ->whereBetween('created_at', [$from, $to])->count();

        // 3) Prospek & SLA.
        $leads = CsLead::query()->with('rental:id,status')
            ->where(fn ($q) => $q->whereBetween('inbound_at', [$from, $to])
                ->orWhere(fn ($w) => $w->whereNull('inbound_at')->whereBetween('created_at', [$from, $to])))
            ->orderBy('id')->get();
        $voided = $leads->where('status', 'dibatalkan');
        $leads = $leads->where('status', '!=', 'dibatalkan');
        // Duplikat: lebih dari satu prospek menunjuk rental konversi yang sama -> hanya yang pertama dihitung.
        $seen = [];
        $dupLeads = 0;
        $leads = $leads->filter(function ($l) use (&$seen, &$dupLeads) {
            if ($l->converted_rental_id) {
                if (isset($seen[$l->converted_rental_id])) {
                    $dupLeads++;

                    return false;
                }
                $seen[$l->converted_rental_id] = true;
            }

            return true;
        });
        $isConverted = fn ($l) => $l->status === 'terkonversi' && $l->rental && $l->rental->status !== 'batal';
        $timed = $leads->filter(fn ($l) => $l->inbound_at && $l->first_response_at)->map(function ($l) use ($s) {
            $l->bm = $this->businessMinutes($l->inbound_at, $l->first_response_at, $s);

            return $l;
        });
        $hasLeadLog = CsLead::exists();
        $hasTimingLog = CsLead::whereNotNull('inbound_at')->whereNotNull('first_response_at')->exists();

        $metric = function (?int $uid) use ($inter, $hasInteractions, $validBookings, $confirmed, $hasConfirmLog, $leads, $isConverted, $timed, $hasLeadLog, $hasTimingLog, $s) {
            $i = $uid ? $inter->where('user_id', $uid) : $inter;
            $b = $uid ? $validBookings->where('confirmed_by', $uid) : $validBookings;
            $l = $uid ? $leads->where('handled_by', $uid) : $leads;
            $t = $uid ? $timed->where('first_response_by', $uid) : $timed;
            $conv = $l->filter($isConverted)->count();
            $within = $t->filter(fn ($x) => $x->bm <= $s['sla_minutes'])->count();

            return [
                'customers' => $this->m($hasInteractions ? $i->pluck('customer_id')->unique()->count() : null, null, $i->count(),
                    'Interaksi customer tercatat (jumlah customer berbeda; isi catatan tidak dibaca)'),
                'bookings' => $this->m($hasConfirmLog ? $b->count() : null, null, $b->count(),
                    'Rental dengan confirmed_by/confirmed_at; status batal dikecualikan'
                    .(($c = ($uid ? $confirmed->where('confirmed_by', $uid) : $confirmed)->where('status', 'batal')->count()) ? " ({$c} batal dikecualikan)" : '')),
                'conversion' => $this->rate($hasLeadLog ? $conv : null, $l->count(),
                    'Log prospek (PIC terakhir/handled_by); prospek dibatalkan & duplikat dikecualikan; konversi ke rental batal = tidak terkonversi'),
                'sla' => $this->rate($hasTimingLog ? $within : null, $t->count(),
                    "Log prospek dengan stempel pesan masuk & respons pertama (first_response_by); ≤ {$s['sla_minutes']} menit jam kerja"),
            ];
        };

        $users = $inter->pluck('user_id')->merge($validBookings->pluck('confirmed_by'))->merge($leads->pluck('handled_by'))
            ->merge($timed->pluck('first_response_by'))->filter()->unique()->values()->all();

        return [
            'users' => $users,
            'metric' => $metric,
            'unattributed' => [
                ['Interaksi tanpa PIC', $inter->whereNull('user_id')->count(), 'interaksi'],
                ['Booking tanpa pelaksana konfirmasi (historis/impor)', $legacyBookings, 'rental'],
                ['Prospek tanpa PIC', $leads->whereNull('handled_by')->count(), 'prospek'],
                ['Respons pertama tanpa nama petugas', $timed->whereNull('first_response_by')->count(), 'prospek'],
            ],
            'quality' => [
                'Prospek dibatalkan (data tidak valid) — dikecualikan' => $voided->count(),
                'Prospek duplikat (rental konversi sama) — dikecualikan' => $dupLeads,
                'Prospek tanpa log stempel waktu (SLA N/A)' => $leads->filter(fn ($l) => ! $l->inbound_at)->count(),
                'Prospek belum ada log respons pertama' => $leads->filter(fn ($l) => $l->inbound_at && ! $l->first_response_at)->count(),
                'Booking terkonfirmasi lalu dibatalkan — dikecualikan' => $confirmed->where('status', 'batal')->count(),
            ],
        ];
    }

    // ------------------------------------------------------------------ Gudang

    private function gudangData(Carbon $from, Carbon $to, array $s): array
    {
        $hos = RentalHandover::query()->with(['items.unit:id,code,name', 'rental:id,number,status'])
            ->where('status', 'selesai')->whereBetween('performed_at', [$from, $to])->orderBy('performed_at')->orderBy('id')->get();
        $cancelledRental = $hos->filter(fn ($h) => $h->rental?->status === 'batal');
        $hos = $hos->reject(fn ($h) => $h->rental?->status === 'batal');
        $voided = RentalHandover::where('status', 'dibatalkan')->whereBetween('performed_at', [$from, $to])->count();

        // Satu unit (rental_item) per arah hanya dihitung SEKALI: pada serah-terima selesai paling awal,
        // termasuk yang di luar rentang (mencegah hitung ganda saat oper tugas / pencatatan ulang).
        $itemIds = $hos->flatMap->items->pluck('rental_item_id')->unique();
        $winner = [];
        RentalHandoverItem::query()->join('rental_handovers as h', 'h.id', '=', 'rental_handover_items.rental_handover_id')
            ->where('h.status', 'selesai')->whereIn('rental_handover_items.rental_item_id', $itemIds)
            ->orderBy('h.performed_at')->orderBy('h.id')
            ->get(['rental_handover_items.rental_item_id', 'h.direction', 'h.id as hid'])
            ->each(function ($r) use (&$winner) {
                $winner[$r->direction.'|'.$r->rental_item_id] ??= $r->hid;
            });

        $dupUnits = 0;
        $counted = $hos->map(function ($h) use ($winner, &$dupUnits) {
            $h->counted_items = $h->items->filter(fn ($it) => ($winner[$h->direction.'|'.$it->rental_item_id] ?? null) === $h->id);
            $dupUnits += $h->items->count() - $h->counted_items->count();

            return $h;
        });
        $dupHandovers = $counted->filter(fn ($h) => $h->items->isNotEmpty() && $h->counted_items->isEmpty());
        $valid = $counted->reject(fn ($h) => $h->items->isNotEmpty() && $h->counted_items->isEmpty());

        $tol = $s['ontime_tolerance'];
        $valid = $valid->map(function ($h) use ($tol) {
            if (! $h->scheduled_at) {
                $h->timing = null; // N/A
            } elseif ($h->performed_at->lte($h->scheduled_at->copy()->addMinutes($tol))) {
                $h->timing = 'tepat';
            } else {
                $h->timing = match ($h->delay_reason) {
                    'internal' => 'terlambat', 'pelanggan' => 'pelanggan', default => 'belum_verifikasi',
                };
            }

            return $h;
        });
        $hasHandoverLog = RentalHandover::exists();

        $metric = function (?int $uid) use ($valid, $hasHandoverLog) {
            $h = $uid ? $valid->where('performed_by', $uid) : $valid;
            $units = $h->sum(fn ($x) => $x->counted_items->count());
            $out = $h->where('direction', 'keluar')->sum(fn ($x) => $x->counted_items->count());
            $judged = $h->whereIn('timing', ['tepat', 'terlambat']);
            $chk = $h->filter(fn ($x) => $x->checklist_total > 0);
            $unverified = $h->where('timing', 'belum_verifikasi')->count();
            $byCustomer = $h->where('timing', 'pelanggan')->count();

            return [
                'units' => $this->m($hasHandoverLog ? $units : null, null, $h->count(),
                    "Item serah-terima (keluar {$out} · masuk ".($units - $out).'); tiap unit per arah dihitung sekali'),
                'ontime' => $this->rate($hasHandoverLog ? $judged->where('timing', 'tepat')->count() : null, $judged->count(),
                    'Serah-terima berjadwal; telat karena pelanggan'.($byCustomer ? " ({$byCustomer})" : '').' & telat belum diverifikasi'
                    .($unverified ? " ({$unverified})" : '').' tidak dihitung', $unverified),
                'checklist' => $this->rate($hasHandoverLog ? $chk->filter(fn ($x) => $x->checklist_done >= $x->checklist_total)->count() : null, $chk->count(),
                    'Serah-terima dengan checklist tercatat; tanpa checklist = N/A'
                    .(($na = $h->count() - $chk->count()) ? " ({$na} tanpa checklist)" : '')),
            ];
        };

        // Historis tanpa catatan serah-terima: rental diambil/kembali di rentang ini tanpa handover sama sekali.
        $legacyOut = Rental::query()->where('status', '!=', 'batal')->whereBetween('picked_up_at', [$from, $to])
            ->whereDoesntHave('handovers', fn ($q) => $q->where('direction', 'keluar'))->withCount('items')->get();
        $legacyIn = Rental::query()->where('status', '!=', 'batal')->whereBetween('returned_at', [$from, $to])
            ->whereDoesntHave('handovers', fn ($q) => $q->where('direction', 'masuk'))->withCount('items')->get();
        $noPic = $valid->whereNull('performed_by');

        $issues = $valid->flatMap(fn ($h) => $h->counted_items->whereNotNull('issue_type')->map(fn ($it) => (object) [
            'date' => $h->performed_at, 'direction' => $h->direction, 'rental_id' => $h->rental_id, 'rental_number' => $h->rental?->number,
            'unit' => $it->unit?->code ?: $it->unit?->name, 'type' => $it->issue_type, 'verification' => $it->issue_verification ?: 'belum',
            'performed_by' => $h->performed_by, 'note' => $it->issue_note,
        ]))->sortBy('date')->values();

        return [
            'users' => $valid->pluck('performed_by')->filter()->unique()->values()->all(),
            'metric' => $metric,
            'issues' => $issues,
            'unattributed' => [
                ['Serah-terima tercatat tanpa pelaksana', $noPic->count(), 'serah-terima · '.$noPic->sum(fn ($x) => $x->counted_items->count()).' unit'],
                ['Pengambilan historis tanpa catatan serah-terima', $legacyOut->count(), 'rental · '.$legacyOut->sum('items_count').' unit'],
                ['Pengembalian historis tanpa catatan serah-terima', $legacyIn->count(), 'rental · '.$legacyIn->sum('items_count').' unit'],
            ],
            'quality' => [
                'Serah-terima duplikat (unit sudah tercatat) — dikecualikan' => $dupHandovers->count(),
                'Unit duplikat dalam serah-terima lain — dikecualikan' => $dupUnits - $dupHandovers->sum(fn ($h) => $h->items->count()),
                'Serah-terima dibatalkan — dikecualikan' => $voided,
                'Serah-terima pada rental batal — dikecualikan' => $cancelledRental->count(),
                'Keterlambatan belum diverifikasi (tidak dihitung sebagai kesalahan)' => $valid->where('timing', 'belum_verifikasi')->count(),
            ],
        ];
    }

    // ------------------------------------------------------------------ skor & target

    /** Target untuk rentang: count dibagi rata harian (target bulanan × hari / 30); rate apa adanya. */
    public function targets(string $team, ?int $userId, int $days, bool $teamTotal = false, int $members = 0): array
    {
        $all = KpiTarget::where('team', $team)->get();
        $out = [];
        foreach (self::METRICS[$team] as $metric => [, $kind]) {
            $default = $all->first(fn ($t) => $t->metric === $metric && $t->user_id === null)?->value;
            if ($teamTotal) {
                // Target tim = jumlah target per petugas (override bila ada) untuk count; rate = target default.
                if ($kind === 'count') {
                    $ids = $members ? User::where('is_active', true)->whereIn('role', self::TEAM_ROLES[$team])->pluck('id') : collect();
                    $sum = $ids->sum(fn ($id) => $all->first(fn ($t) => $t->metric === $metric && $t->user_id === $id)?->value ?? $default ?? 0);
                    $v = $sum ?: null;
                } else {
                    $v = $default;
                }
            } else {
                $v = $all->first(fn ($t) => $t->metric === $metric && $t->user_id === $userId)?->value ?? $default;
            }
            $out[$metric] = $v === null ? null : ($kind === 'count' ? round($v * $days / 30, 1) : (float) $v);
        }

        return $out;
    }

    private function scoreRow(string $team, array $metrics, array $targets, array $s): array
    {
        $comp = [];
        foreach (self::METRICS[$team] as $key => [, $kind, $component]) {
            $m = $metrics[$key];
            $t = $targets[$key];
            $metrics[$key]['target'] = $t;
            $metrics[$key]['score'] = ($m['value'] === null || ! $t) ? null : min(1, $m['value'] / $t) * 100;
            $metrics[$key]['small_sample'] = $kind === 'rate' && $m['den'] !== null && $m['den'] < $s['min_sample'];
            $comp[$component][] = $key;
        }
        $components = [];
        $missing = [];
        foreach ($comp as $c => $keys) {
            $scores = collect($keys)->map(fn ($k) => $metrics[$k]['score']);
            $score = $scores->contains(null) ? null : $scores->avg();
            $components[$c] = $score;
            foreach ($keys as $k) {
                $m = $metrics[$k];
                if ($m['value'] === null) {
                    $missing[] = self::METRICS[$team][$k][0].': data N/A';
                } elseif (! $m['target']) {
                    $missing[] = self::METRICS[$team][$k][0].': target belum diatur';
                } elseif ($m['small_sample']) {
                    $missing[] = self::METRICS[$team][$k][0].": sampel {$m['den']} < {$s['min_sample']}";
                }
            }
        }
        $weights = $s['weights'][$team];
        $total = null;
        if (! $missing && abs(array_sum($weights) - 100) < 0.01) {
            $total = collect($components)->map(fn ($v, $c) => $v * $weights[$c] / 100)->sum();
        }
        if (abs(array_sum($weights) - 100) >= 0.01) {
            $missing[] = 'Bobot tidak berjumlah 100%';
        }

        return ['metrics' => $metrics, 'components' => $components, 'total' => $total, 'missing' => $missing];
    }

    private function m(?float $value, ?int $den, int $n, string $source, int $pending = 0): array
    {
        return ['value' => $value, 'num' => $value, 'den' => $den, 'n' => $n, 'source' => $source, 'pending' => $pending, 'unit' => ''];
    }

    private function rate(?int $num, int $den, string $source, int $pending = 0): array
    {
        return [
            'value' => ($num === null || $den === 0) ? null : $num / $den * 100,
            'num' => $num, 'den' => $den, 'n' => $den, 'source' => $source, 'pending' => $pending, 'unit' => '%',
        ];
    }
}
