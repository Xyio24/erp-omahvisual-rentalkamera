<?php

namespace App\Http\Controllers;

use App\Models\Rental;
use App\Models\RentalHandover;
use App\Models\RentalHandoverItem;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Serah-terima barang (Gudang). Pelaksana = pengguna yang login dan mencatat.
 * Tidak mengubah status rental maupun jurnal — itu tetap dilakukan Kasir/CS di invoice.
 * Hanya nomor invoice, jadwal dan unit yang ditampilkan (tanpa data pribadi pelanggan).
 */
class HandoverController extends Controller
{
    public function index()
    {
        $rentals = Rental::query()->with(['items.unit:id,code,name', 'handovers' => fn ($q) => $q->where('status', 'selesai')->with('items:id,rental_handover_id,rental_item_id')])
            ->where('status', '!=', 'batal')
            ->where(fn ($q) => $q->where(fn ($w) => $w->whereIn('status', ['booking', 'disewa'])->where('pickup_at', '<=', now()->addDays(2)))
                ->orWhereHas('handovers', fn ($h) => $h->where('status', 'selesai')->where('direction', 'keluar')->where('performed_at', '>=', now()->subDays(60))))
            ->orderBy('pickup_at')->limit(300)->get();

        $out = $rentals->map(fn ($r) => [$r, $this->pending($r, 'keluar')])->filter(fn ($x) => $x[1]->isNotEmpty() && in_array($x[0]->status, ['booking', 'disewa'], true));
        $in = $rentals->map(fn ($r) => [$r, $this->pending($r, 'masuk')->filter(fn ($it) => $this->handedOut($r, $it->id) || $r->status === 'disewa')])
            ->filter(fn ($x) => $x[1]->isNotEmpty())->sortBy(fn ($x) => $x[0]->due_at)->values();

        return view('handovers.index', [
            'title' => 'Serah-Terima Barang',
            'out' => $out->values(), 'in' => $in,
            'recent' => RentalHandover::with(['rental:id,number', 'performer:id,name'])->withCount('items')->latest('performed_at')->limit(30)->get(),
        ]);
    }

    public function create(Request $request)
    {
        $v = $request->validate(['rental' => 'required|exists:rentals,id', 'direction' => 'required|in:keluar,masuk']);
        $rental = Rental::with(['items.unit', 'handovers.items'])->findOrFail($v['rental']);
        abort_if($rental->status === 'batal', 422, 'Rental sudah dibatalkan.');

        return view('handovers.form', [
            'title' => 'Catat Serah-Terima '.RentalHandover::DIRECTIONS[$v['direction']].' — '.$rental->number,
            'rental' => $rental, 'direction' => $v['direction'], 'pending' => $this->pending($rental, $v['direction']),
            'colleagues' => User::where('is_active', true)->whereIn('role', ['gudang', 'pic'])->where('id', '!=', $request->user()->id)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'rental_id' => 'required|exists:rentals,id', 'direction' => 'required|in:keluar,masuk',
            'performed_at' => 'required|date|before_or_equal:'.now()->addMinutes(5)->toDateTimeString(),
            'items' => 'required|array|min:1', 'items.*' => 'integer',
            'issue' => 'array', 'issue.*' => 'nullable|in:'.implode(',', array_keys(RentalHandoverItem::ISSUES)),
            'issue_note' => 'array', 'issue_note.*' => 'nullable|string|max:255',
            'checklist' => 'array', 'checklist.*' => 'string',
            'handoff_from' => 'nullable|exists:users,id', 'notes' => 'nullable|string|max:255',
        ]);
        $userId = $request->user()->id;

        $handover = DB::transaction(function () use ($v, $userId) {
            $rental = Rental::lockForUpdate()->with(['items', 'handovers.items'])->findOrFail($v['rental_id']);
            if ($rental->status === 'batal') {
                throw ValidationException::withMessages(['rental_id' => 'Rental sudah dibatalkan.']);
            }
            $pending = $this->pending($rental, $v['direction'])->keyBy('id');
            $chosen = collect($v['items'])->map(fn ($id) => (int) $id)->unique();
            if ($chosen->diff($pending->keys())->isNotEmpty()) {
                throw ValidationException::withMessages(['items' => 'Sebagian unit sudah tercatat serah-terima '.$v['direction'].' (cegah dobel). Muat ulang halaman.']);
            }
            $list = array_keys(RentalHandover::CHECKLIST[$v['direction']]);
            $checked = array_values(array_intersect($list, $v['checklist'] ?? []));

            $h = RentalHandover::create([
                'rental_id' => $rental->id, 'direction' => $v['direction'], 'performed_by' => $userId,
                'handoff_from' => ($v['handoff_from'] ?? null) && (int) $v['handoff_from'] !== $userId ? $v['handoff_from'] : null,
                'scheduled_at' => $v['direction'] === 'keluar' ? $rental->pickup_at : $rental->due_at, 'performed_at' => $v['performed_at'],
                'checklist_total' => count($list), 'checklist_done' => count($checked), 'checklist' => $checked,
                'created_by' => $userId, 'notes' => $v['notes'] ?? null,
            ]);
            foreach ($chosen as $id) {
                $issue = $v['issue'][$id] ?? null;
                $h->items()->create([
                    'rental_item_id' => $id, 'rental_unit_id' => $pending[$id]->rental_unit_id,
                    'issue_type' => $issue ?: null, 'issue_verification' => $issue ? 'belum' : null,
                    'issue_note' => $issue ? ($v['issue_note'][$id] ?? null) : null,
                ]);
            }

            return $h;
        });

        return redirect()->route('handovers.index')->with('success', "Serah-terima {$handover->direction} tercatat ({$handover->items()->count()} unit).");
    }

    /** Batalkan catatan salah input: pelaksananya sendiri di hari yang sama, atau Owner/Super Admin. */
    public function void(Request $request, RentalHandover $handover)
    {
        $u = $request->user();
        $own = $handover->performed_by === $u->id && $handover->created_at->isToday();
        abort_unless($own || $u->hasRole('super_admin'), 403, 'Hanya pelaksana (di hari yang sama) atau Owner/Super Admin yang bisa membatalkan.');
        $handover->update(['status' => 'dibatalkan']);

        return back()->with('success', 'Catatan serah-terima dibatalkan dan tidak dihitung.');
    }

    /** Item rental yang belum punya serah-terima SELESAI di arah ini. */
    private function pending(Rental $rental, string $direction): Collection
    {
        $done = $rental->handovers->where('status', 'selesai')->where('direction', $direction)->flatMap->items->pluck('rental_item_id')->all();

        return $rental->items->reject(fn ($it) => in_array($it->id, $done, true))->values();
    }

    private function handedOut(Rental $rental, int $itemId): bool
    {
        return $rental->handovers->where('status', 'selesai')->where('direction', 'keluar')->flatMap->items->contains('rental_item_id', $itemId);
    }
}
