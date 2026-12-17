<?php

namespace App\Services;

use App\Models\Competitor;
use App\Models\KpiEntry;
use App\Models\KpiMetric;
use App\Models\PlanTask;
use App\Models\Rental;
use App\Models\RentalItem;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rencana 90 hari: periode, jalur target mingguan, status scorecard, hitung otomatis dari data rental,
 * dan data awal (metrik, benchmark, rencana kerja) yang dimuat atas permintaan pengguna.
 */
class MarketingPlanService
{
    public const DEFAULT_START = '2026-12-15';

    public const DEFAULT_WEEKS = 13;

    public const STATUS_LABELS = ['hijau' => 'Hijau', 'kuning' => 'Kuning', 'merah' => 'Merah', 'abu' => 'Abu-abu'];

    public const STATUS_BADGES = ['hijau' => 'badge-green', 'kuning' => 'badge-amber', 'merah' => 'badge-red', 'abu' => 'badge-gray'];

    public function start(): Carbon
    {
        return Carbon::parse(Setting::get('plan90_start', self::DEFAULT_START))->startOfDay();
    }

    public function weeks(): int
    {
        return max(1, (int) Setting::get('plan90_weeks', self::DEFAULT_WEEKS));
    }

    public function autoEnabled(): bool
    {
        return (bool) (int) Setting::get('kpi_auto_enabled', '0');
    }

    public function weekStart(int $week): Carbon
    {
        return $this->start()->addWeeks($week - 1);
    }

    /** Minggu berjalan menurut tanggal, dibatasi 1..jumlah minggu. */
    public function currentWeek(?Carbon $now = null): int
    {
        $days = (int) floor($this->start()->diffInDays(($now ?? now())->copy()->startOfDay(), false));

        return max(1, min($this->weeks(), intdiv(max(0, $days), 7) + 1));
    }

    /** Target jalur untuk minggu ke-$week (linear dari baseline ke target akhir). */
    public function weekTarget(KpiMetric $m, int $week): ?float
    {
        $final = $m->finalTarget();
        if ($final === null) {
            return null;
        }
        if (in_array($m->target_mode, ['pct_change', 'pts_change'], true)) {
            $b = (float) $m->baseline;

            return $b + ($final - $b) * min($week, $this->weeks()) / $this->weeks();
        }

        return $final;
    }

    /** hijau = sesuai jalur; kuning = 80–99% jalur; merah = di bawah itu; abu = data/baseline belum ada. */
    public function status(KpiMetric $m, ?float $actual, int $week): string
    {
        $target = $this->weekTarget($m, $week);
        if ($actual === null || $target === null) {
            return 'abu';
        }
        if ($m->direction === 'lower') {
            if ($actual <= $target + 1e-9) {
                return 'hijau';
            }
            if ($target <= 0) {
                return 'merah';
            }

            return $actual <= $target * 1.2 ? 'kuning' : 'merah';
        }
        if ($actual >= $target - 1e-9) {
            return 'hijau';
        }
        if ($target <= 0) {
            return 'hijau';
        }

        return $actual >= $target * 0.8 ? 'kuning' : 'merah';
    }

    /** Selisih aktual vs jalur: dalam % untuk rupiah/jumlah, dalam poin untuk persen. */
    public function gap(KpiMetric $m, ?float $actual, int $week): ?string
    {
        $target = $this->weekTarget($m, $week);
        if ($actual === null || $target === null) {
            return null;
        }
        if ($m->unit === 'persen') {
            return sprintf('%+.1f poin', $actual - $target);
        }
        if ($target == 0.0) {
            return $m->format($actual - $target);
        }

        return sprintf('%+.1f%%', ($actual - $target) / abs($target) * 100);
    }

    /** Baris scorecard satu minggu. */
    public function scorecard(int $week): Collection
    {
        $ws = $this->weekStart($week);
        $metrics = KpiMetric::where('is_active', true)->orderBy('sort')->orderBy('id')->get();
        $entries = KpiEntry::whereDate('week_start', $ws->toDateString())->get()->keyBy('kpi_metric_id');
        $auto = $this->autoEnabled() ? $this->autoValues($ws) : [];

        return $metrics->map(function (KpiMetric $m) use ($entries, $auto, $week) {
            $entry = $entries->get($m->id);
            $manual = $entry?->actual !== null ? (float) $entry->actual : null;
            $system = $m->auto_key ? ($auto[$m->auto_key] ?? null) : null;
            $actual = $manual ?? $system;

            return (object) [
                'metric' => $m, 'entry' => $entry, 'manual' => $manual, 'system' => $system, 'actual' => $actual,
                'target' => $this->weekTarget($m, $week), 'final' => $m->finalTarget(),
                'gap' => $this->gap($m, $actual, $week), 'status' => $this->status($m, $actual, $week),
            ];
        });
    }

    /** Status semua minggu untuk ringkasan tren. */
    public function statusHistory(): array
    {
        $metrics = KpiMetric::where('is_active', true)->orderBy('sort')->orderBy('id')->get();
        $entries = KpiEntry::whereNotNull('actual')->get()->groupBy('kpi_metric_id');
        $start = $this->start();
        $out = [];
        foreach ($metrics as $m) {
            $byWeek = [];
            foreach ($entries->get($m->id, collect()) as $e) {
                $w = intdiv((int) $start->diffInDays($e->week_start, false), 7) + 1;
                if ($w >= 1 && $w <= $this->weeks()) {
                    $byWeek[$w] = $this->status($m, (float) $e->actual, $w);
                }
            }
            $out[$m->id] = $byWeek;
        }

        return $out;
    }

    /**
     * Angka otomatis dari tabel rental ERP untuk satu minggu (Senin–Minggu).
     * Hanya dipakai bila konektor web rental → ERP sudah aktif (pengaturan kpi_auto_enabled).
     */
    public function autoValues(Carbon $weekStart): array
    {
        $from = $weekStart->copy()->startOfDay();
        $to = $from->copy()->addDays(7);

        $done = Rental::where('status', 'selesai')->where('returned_at', '>=', $from)->where('returned_at', '<', $to);
        $omzet = (float) (clone $done)->sum(DB::raw('subtotal - discount'));
        $booking = (clone $done)->count();

        $byPickup = Rental::where('pickup_at', '>=', $from)->where('pickup_at', '<', $to);
        $cancel = (clone $byPickup)->where('status', 'batal')->count();
        $finished = (clone $byPickup)->where('status', 'selesai')->count();

        $windowFrom = $to->copy()->subDays(90);
        $perCustomer = Rental::where('status', 'selesai')->where('returned_at', '>=', $windowFrom)->where('returned_at', '<', $to)
            ->select('customer_id', DB::raw('count(*) as n'))->groupBy('customer_id')->pluck('n');

        return [
            'omzet_bersih' => $omzet,
            'booking_selesai' => (float) $booking,
            'rasio_batal' => ($cancel + $finished) > 0 ? round($cancel / ($cancel + $finished) * 100, 1) : null,
            'repeat' => $perCustomer->count() > 0 ? round($perCustomer->filter(fn ($n) => $n >= 2)->count() / $perCustomer->count() * 100, 1) : null,
            'double_booking' => (float) $this->doubleBookings($from, $to),
        ];
    }

    /** Jumlah pasangan invoice (tidak batal) yang memakai unit sama di jam yang bertumpuk, salah satunya mulai di minggu ini. */
    public function doubleBookings(Carbon $from, Carbon $to): int
    {
        $items = RentalItem::query()->join('rentals', 'rentals.id', '=', 'rental_items.rental_id')
            ->where('rentals.status', '!=', 'batal')
            ->where('rentals.due_at', '>', $from->copy()->subDays(60))->where('rentals.pickup_at', '<', $to)
            ->get(['rental_items.rental_unit_id', 'rentals.id as rid', 'rentals.pickup_at', 'rentals.due_at']);

        $pairs = [];
        foreach ($items->groupBy('rental_unit_id') as $list) {
            $list = $list->values();
            for ($i = 0; $i < $list->count(); $i++) {
                for ($j = $i + 1; $j < $list->count(); $j++) {
                    $a = $list[$i];
                    $b = $list[$j];
                    if ($a->rid === $b->rid) {
                        continue;
                    }
                    $aStart = Carbon::parse($a->pickup_at);
                    $bStart = Carbon::parse($b->pickup_at);
                    $overlap = $aStart->lt(Carbon::parse($b->due_at)) && $bStart->lt(Carbon::parse($a->due_at));
                    $inWeek = $aStart->betweenIncluded($from, $to->copy()->subSecond()) || $bStart->betweenIncluded($from, $to->copy()->subSecond());
                    if ($overlap && $inWeek) {
                        $pairs[min($a->rid, $b->rid).'-'.max($a->rid, $b->rid)] = true;
                    }
                }
            }
        }

        return count($pairs);
    }

    // ===== Data awal (dimuat lewat tombol, hanya bila tabel masih kosong) =====

    public function loadDefaultMetrics(): int
    {
        if (KpiMetric::exists()) {
            return 0;
        }
        $rows = [
            ['omzet_bersih', 'Omzet bersih', 'Sewa invoice selesai − diskon − refund; tanpa deposit/jaminan, denda terpisah', 'Ekspor invoice web rental', 'rupiah', 'higher', 'pct_change', 15, 'Admin keuangan', 'omzet_bersih'],
            ['booking_selesai', 'Booking selesai', 'Jumlah booking berstatus selesai', 'Status booking web rental', 'jumlah', 'higher', 'pct_change', 15, 'Admin / CS', 'booking_selesai'],
            ['rasio_batal', 'Rasio batal', 'Batal ÷ (selesai + batal)', 'Status booking web rental', 'persen', 'lower', 'keep_baseline', null, 'Admin / CS', 'rasio_batal'],
            ['repeat', 'Pelanggan kembali', 'Pelanggan ≥ 2 rental selesai dalam 90 hari ÷ pelanggan aktif 90 hari', 'ID member web rental (agregat)', 'persen', 'higher', 'pts_change', 5, 'Marketing', 'repeat'],
            ['utilisasi', 'Utilisasi alat utama', 'Hari-unit tersewa ÷ hari-unit tersedia (unit tidak rusak/servis)', 'Kalender booking + daftar unit', 'persen', 'higher', 'pts_change', 10, 'PIC Inventaris', null],
            ['margin', 'Margin kontribusi', '(Omzet bersih − biaya variabel) ÷ omzet bersih', 'Invoice + pengeluaran + bagi hasil investor', 'persen', 'higher', 'keep_baseline', null, 'Admin keuangan', null],
            ['respons_chat', 'Chat dijawab ≤ 15 menit', 'Chat pertama dibalas ≤ 15 menit ÷ sampel 30 chat jam kerja', 'Log WA Business (tanpa nama/nomor)', 'persen', 'higher', 'absolute', 90, 'Admin / CS', null],
            ['serah_terima', 'Serah-terima tepat waktu', 'Serah-terima ≤ 15 menit dari jadwal ÷ total serah-terima', 'Checklist serah-terima harian', 'persen', 'higher', 'absolute', 95, 'Kasir', null],
            ['double_booking', 'Double booking', 'Jumlah kejadian unit sama dijadwalkan bertumpuk', 'Kalender booking + laporan insiden', 'jumlah', 'lower', 'absolute', 0, 'PIC Inventaris', 'double_booking'],
        ];
        foreach ($rows as $i => [$code, $name, $formula, $source, $unit, $dir, $mode, $value, $pic, $auto]) {
            KpiMetric::create(['code' => $code, 'name' => $name, 'formula' => $formula, 'source' => $source, 'unit' => $unit,
                'direction' => $dir, 'target_mode' => $mode, 'target_value' => $value, 'pic' => $pic, 'auto_key' => $auto,
                'baseline_note' => 'Belum ada baseline', 'sort' => $i + 1]);
        }

        return count($rows);
    }

    public function loadDefaultCompetitors(): int
    {
        if (Competitor::exists()) {
            return 0;
        }
        $radar = 'https://radarmalang.jawapos.com/lifestyle/815673278/dari-dslr-hingga-mirrorless-3-tempat-sewa-kamera-di-malang-dengan-koleksi-lengkap-dan-terbaik?page=2';
        $pergi = 'https://pergimulu.com/sewa-kamera-malang/';
        $rows = [
            ['name' => 'Swandudes Creative Production', 'area' => 'Mojolangu, Lowokwaru', 'equipment' => 'Mirrorless Canon/Sony/Fuji', 'price_min' => 110000, 'price_max' => 140000, 'price_basis' => '24 jam',
                'package_contents' => 'Kamera + tas + charger + panduan pakai', 'booking_method' => 'WA lewat Instagram', 'source_url' => $radar, 'source_date' => 'Feb 2025', 'notes' => 'Sewa harian & mingguan, promo bulanan'],
            ['name' => 'Kamera Malang Rental', 'area' => 'Mulyoagung, Dau (Kab. Malang)', 'equipment' => 'Kamera (rentang)', 'price_min' => 55000, 'price_max' => 225000, 'price_basis' => '12 jam',
                'package_contents' => 'Paket live, cinema, DSLR & mirrorless', 'requirements' => 'KTP; sewa > 1 kamera minimal 5 identitas', 'booking_method' => 'Reservasi sedini mungkin', 'source_url' => $radar, 'source_date' => 'Feb 2025'],
            ['name' => 'Resma Camera', 'area' => 'Ketawanggede, Lowokwaru', 'equipment' => 'DSLR', 'price_min' => 30000, 'price_max' => 40000, 'price_basis' => '12 jam',
                'package_contents' => 'Memori, baterai, charger, housing underwater', 'booking_method' => 'Punya website', 'source_url' => $pergi, 'source_date' => 'Daftar 2023', 'notes' => 'Rp40.000 per hari saat akhir pekan; data 2022: Canon 60D Rp120.000/hari'],
            ['name' => 'Titik Fokus', 'area' => 'Sukoharjo, Klojen', 'equipment' => 'Kamera standar', 'price_min' => 35000, 'price_max' => null, 'price_basis' => 'per hari',
                'source_url' => $pergi, 'source_date' => 'Daftar 2023', 'notes' => 'Cabang di beberapa kota'],
            ['name' => 'Sahabat Rental', 'area' => 'Klojen', 'equipment' => 'Nikon D3200', 'price_min' => 60000, 'price_max' => null, 'price_basis' => 'per hari',
                'requirements' => '3–4 kartu identitas', 'source_url' => $pergi, 'source_date' => 'Daftar 2023'],
            ['name' => 'Kambers (Solo, pembanding luar kota)', 'area' => 'Surakarta', 'is_outside_city' => true, 'equipment' => 'Paket Cinematic A6400 + gimbal + 2 lensa', 'price_min' => 373000, 'price_max' => null, 'price_basis' => '24 jam',
                'package_contents' => 'Paket per kebutuhan dengan isi tertulis; A6000 + 50mm Rp155.000; Podcast A6400 Rp495.000', 'requirements' => 'KTP/SIM + DP', 'delivery' => 'Antar/COD area tertentu, ongkir sesuai jarak',
                'booking_method' => 'Katalog web + checkout + WA', 'rating' => 5.0, 'review_count' => 2397, 'source_url' => 'https://kambers.id/?brand=SONY&cat=PAKET&q=', 'source_date' => 'Tanpa tanggal (© 2026)'],
        ];
        foreach ($rows as $r) {
            Competitor::create($r + ['checked_at' => '2026-12-14']);
        }

        return count($rows);
    }

    public function loadDefaultTasks(): int
    {
        if (PlanTask::exists()) {
            return 0;
        }
        $rows = [
            [1, 'Baseline', 'Ekspor invoice 90 hari + 5 uji cakupan; mulai log chat, checklist serah-terima, log double booking; tetapkan alat utama & jam kerja', 'Hasil uji cakupan; 3 log berjalan sejak hari 1', 'Admin keuangan, Admin / CS, PIC Inventaris'],
            [2, 'Baseline + benchmark', 'Lengkapi benchmark Google Maps/IG 5 pesaing; cek info publik Omah Visual (reservasi minimal 3 hari); daftar biaya variabel & tetap; rapat kalibrasi target', 'Baseline terisi atau abu-abu; target dikunci; PIC ditetapkan', 'Marketing, Admin keuangan, Owner'],
            [3, 'Respons', 'Jadwal jaga chat; 10 template balasan; balasan otomatis di luar jam kerja; konfirmasi H-1 semua booking', 'Respons ≤ 15 menit naik; jadwal jaga tertulis', 'Admin / CS'],
            [4, 'Stok dan kalender', 'Audit fisik unit vs daftar; status rusak/servis; satu kalender booking acuan; aturan siapa boleh ubah jadwal', 'Selisih stok 0; unit menganggur > 14 hari tercatat', 'PIC Inventaris'],
            [5, 'Checklist + paket A', 'Checklist serah-terima final; rancang paket unggulan A dengan isi tertulis & hitungan margin; tawarkan di chat', 'Checklist dipakai 100%; paket A ditawarkan ke semua penanya cocok', 'Kasir, Marketing'],
            [6, 'Paket B + evaluasi', 'Rancang paket B; hitung tingkat ambil & margin paket A', 'Keputusan lanjut/ubah/stop paket A', 'Marketing, Admin keuangan'],
            [7, 'Promosi kecil 1', 'Konten organik paket unggulan dengan kode promo khusus; iklan berbayar hanya bila di-ACC', 'Chat & booking dari kode promo; margin promo', 'Marketing'],
            [8, 'Repeat', 'Pesan terima kasih + pengingat sewa berikutnya (hanya yang setuju dihubungi); minta ulasan Google', 'Rasio repeat & jumlah ulasan baru', 'Marketing, Admin / CS'],
            [9, 'Utilisasi', 'Tarif durasi panjang (3 & 7 hari) untuk alat menganggur; paket konten Ramadan', 'Utilisasi alat menganggur naik; margin tidak turun', 'PIC Inventaris, Marketing'],
            [10, 'Evaluasi promosi', 'Bandingkan promo 1, repeat, tarif durasi panjang: biaya, booking tambahan, margin', 'Daftar yang dilanjutkan & dihentikan', 'Owner, Marketing'],
            [11, 'Persiapan Lebaran', 'Kapasitas alat untuk puncak Lebaran; aturan DP & batas booking; konfirmasi ganda alat paling diminati', 'Nol double booking; daftar tunggu tertulis', 'PIC Inventaris, Admin / CS'],
            [12, 'Konsolidasi', 'SOP final (chat, serah-terima, kalender, paket); draft laporan 90 hari; usulan target kuartal berikutnya', 'SOP disahkan; laporan siap review hari 90', 'Owner, semua PIC'],
        ];
        foreach ($rows as [$week, $focus, $title, $output, $pic]) {
            PlanTask::create(['week_no' => $week, 'focus' => $focus, 'title' => $title, 'output' => $output, 'pic' => $pic,
                'due_date' => $this->weekStart($week)->addDays(6)->toDateString()]);
        }

        return count($rows);
    }
}
