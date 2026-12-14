<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\HamperProgram;
use App\Models\HamperRecipient;
use App\Services\CustomerAnalytics;
use App\Services\MarketingService;
use Illuminate\Http\Request;

class HamperController extends Controller
{
    public function __construct(private MarketingService $service) {}

    public function index()
    {
        $programs = HamperProgram::orderByDesc('created_at')->get()
            ->map(fn ($p) => $p->setAttribute('summary', $this->service->hamperSummary($p)));

        return view('marketing.hampers.index', ['title' => 'Hampers & Reward', 'programs' => $programs]);
    }

    public function create()
    {
        return view('marketing.hampers.form', ['title' => 'Program Hampers Baru', 'program' => new HamperProgram([
            'min_rentals' => 5, 'count_from' => now()->startOfYear(), 'count_to' => now(),
        ])]);
    }

    public function store(Request $request)
    {
        $program = HamperProgram::create($this->validated($request));

        return redirect()->route('marketing.hampers.show', $program)->with('success', 'Program hampers dibuat. Klik "Masukkan calon penerima" untuk mengisi daftar otomatis.');
    }

    public function show(HamperProgram $hamper)
    {
        $recipients = $hamper->recipients()->with('customer')->get();
        $stats = CustomerAnalytics::aggregateQuery($hamper->count_from, $hamper->count_to)
            ->whereIn('customer_id', $recipients->pluck('customer_id'))->get()->keyBy('customer_id');

        return view('marketing.hampers.show', [
            'title' => $hamper->name, 'program' => $hamper, 'recipients' => $recipients->sortBy(fn ($r) => array_search($r->status, array_keys(HamperRecipient::STATUSES)).'-'.$r->customer->name),
            'stats' => $stats, 'summary' => $this->service->hamperSummary($hamper),
            'candidates' => $this->service->hamperCandidates($hamper),
            'costs' => $hamper->expenses()->with('paymentAccount')->orderByDesc('date')->get(),
        ]);
    }

    public function edit(HamperProgram $hamper)
    {
        return view('marketing.hampers.form', ['title' => 'Ubah Program Hampers', 'program' => $hamper]);
    }

    public function update(Request $request, HamperProgram $hamper)
    {
        $hamper->update($this->validated($request));

        return redirect()->route('marketing.hampers.show', $hamper)->with('success', 'Program hampers diperbarui.');
    }

    public function destroy(HamperProgram $hamper)
    {
        if ($hamper->expenses()->exists()) {
            return back()->withErrors(['hamper' => 'Program sudah punya biaya tercatat, tidak bisa dihapus.']);
        }
        $hamper->delete();

        return redirect()->route('marketing.hampers.index')->with('success', 'Program hampers dihapus.');
    }

    public function generate(HamperProgram $hamper)
    {
        $n = $this->service->generateRecipients($hamper);

        return back()->with('success', $n ? "$n customer ditambahkan sebagai calon penerima." : 'Tidak ada customer baru yang memenuhi kriteria.');
    }

    public function addRecipient(Request $request, HamperProgram $hamper)
    {
        $data = $request->validate(['customer_id' => 'required|exists:customers,id', 'note' => 'nullable|string|max:255']);
        $hamper->recipients()->firstOrCreate(['customer_id' => $data['customer_id']], ['status' => 'disetujui', 'note' => $data['note'] ?? 'Ditambahkan manual']);

        return back()->with('success', 'Penerima ditambahkan.');
    }

    public function updateRecipients(Request $request, HamperProgram $hamper)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1', 'ids.*' => 'integer',
            'status' => 'required|in:'.implode(',', array_keys(HamperRecipient::STATUSES)),
            'sent_at' => 'nullable|date',
        ], ['ids.required' => 'Centang minimal satu penerima.']);
        $update = ['status' => $data['status']];
        if (in_array($data['status'], ['dikirim', 'diterima'])) {
            $update['sent_at'] = $data['sent_at'] ?? now()->toDateString();
        }
        $n = $hamper->recipients()->whereIn('id', $data['ids'])->update($update);

        return back()->with('success', "$n penerima diubah menjadi ".HamperRecipient::STATUSES[$data['status']].'.');
    }

    public function destroyRecipient(HamperRecipient $recipient)
    {
        $recipient->delete();

        return back()->with('success', 'Penerima dihapus dari daftar.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:255', 'occasion' => 'nullable|string|max:255', 'send_date' => 'nullable|date',
            'min_rentals' => 'nullable|integer|min:0', 'min_spent' => 'nullable|numeric|min:0',
            'count_from' => 'nullable|date', 'count_to' => 'nullable|date|after_or_equal:count_from',
            'segments' => 'nullable|array', 'segments.*' => 'in:'.implode(',', array_keys(CustomerAnalytics::SEGMENTS)),
            'budget_per_package' => 'nullable|numeric|min:0', 'package_contents' => 'nullable|string',
            'status' => 'required|in:'.implode(',', array_keys(HamperProgram::STATUSES)), 'notes' => 'nullable|string',
        ]);
        $data['segments'] = $data['segments'] ?? null;
        $data['budget_per_package'] = (float) ($data['budget_per_package'] ?? 0);
        $data['min_rentals'] = $data['min_rentals'] ?: null;
        $data['min_spent'] = $data['min_spent'] ?: null;

        return $data;
    }
}
