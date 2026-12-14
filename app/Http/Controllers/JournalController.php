<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Journal;
use App\Services\JournalService;
use Illuminate\Http\Request;

class JournalController extends Controller
{
    public function __construct(private JournalService $service) {}

    public function index(Request $request)
    {
        $from = $request->input('from', now()->startOfMonth()->toDateString());
        $to = $request->input('to', now()->endOfMonth()->toDateString());
        $journals = Journal::with('lines.account')
            ->whereBetween('date', [$from, $to.' 23:59:59'])
            ->when($request->source, fn ($q, $s) => $q->where('source', $s))
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('description', 'like', "%$s%")->orWhere('number', 'like', "%$s%")))
            ->orderBy('date')->orderBy('id')->paginate(50)->withQueryString();

        return view('journals.index', ['title' => 'Jurnal Umum', 'journals' => $journals, 'from' => $from, 'to' => $to]);
    }

    public function create()
    {
        return view('journals.create', ['title' => 'Jurnal Umum Baru', 'accounts' => Account::where('is_active', true)->orderBy('code')->get()]);
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'date' => 'required|date', 'description' => 'required|string|max:255',
            'lines' => 'required|array|min:2',
            'lines.*.account_id' => 'nullable|exists:accounts,id',
            'lines.*.debit' => 'nullable|numeric|min:0', 'lines.*.credit' => 'nullable|numeric|min:0',
            'lines.*.memo' => 'nullable|string|max:255',
        ]);
        $lines = collect($v['lines'])->filter(fn ($l) => ! empty($l['account_id']))
            ->map(fn ($l) => ['account' => (int) $l['account_id'], 'debit' => (float) ($l['debit'] ?? 0), 'credit' => (float) ($l['credit'] ?? 0), 'memo' => $l['memo'] ?? null])
            ->values()->all();
        $journal = $this->service->post($v['date'], $v['description'], $lines);

        return redirect()->route('journals.show', $journal)->with('success', "Jurnal {$journal->number} disimpan.");
    }

    public function show(Journal $journal)
    {
        $journal->load('lines.account', 'creator');

        return view('journals.show', ['title' => 'Jurnal '.$journal->number, 'journal' => $journal]);
    }

    public function destroy(Journal $journal)
    {
        abort_unless($journal->source === 'manual', 403, 'Jurnal otomatis hanya bisa dihapus dari transaksi asalnya.');
        $this->service->delete($journal);

        return redirect()->route('journals.index')->with('success', 'Jurnal dihapus.');
    }
}
