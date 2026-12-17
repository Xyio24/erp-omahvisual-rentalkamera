<?php

namespace App\Http\Controllers;

use App\Models\CsLead;
use App\Models\Rental;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Log prospek CS/Frontline: hanya kanal & stempel waktu (pesan masuk, respons pertama), PIC, status.
 * Tidak ada isi chat, nama, nomor HP, atau data pribadi lain yang disimpan.
 */
class LeadController extends Controller
{
    public const CHANNELS = ['whatsapp' => 'WhatsApp', 'instagram' => 'Instagram DM', 'telepon' => 'Telepon', 'datang' => 'Datang langsung', 'web' => 'Web rental', 'lainnya' => 'Lainnya'];

    public function index(Request $request)
    {
        $v = $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date', 'status' => 'nullable|in:'.implode(',', array_keys(CsLead::STATUSES))]);
        $from = Carbon::parse($v['from'] ?? now()->subDays(6))->startOfDay();
        $to = Carbon::parse($v['to'] ?? now())->endOfDay();

        $leads = CsLead::query()->with('rental:id,number')
            ->whereBetween('inbound_at', [$from, $to])
            ->when($v['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('inbound_at')->limit(300)->get();

        return view('leads.index', [
            'title' => 'Log Prospek', 'leads' => $leads, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'status' => $v['status'] ?? null,
            'names' => User::pluck('name', 'id'),
            'colleagues' => User::where('is_active', true)->whereIn('role', ['cs', 'kasir'])->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        $v = $request->validate([
            'channel' => 'required|in:'.implode(',', array_keys(self::CHANNELS)),
            'inbound_at' => 'required|date|before_or_equal:'.now()->addMinutes(5)->toDateTimeString(),
            'responded' => 'nullable|boolean',
            'first_response_at' => 'nullable|required_if:responded,1|date|after_or_equal:inbound_at|before_or_equal:'.now()->addMinutes(5)->toDateTimeString(),
        ]);
        $uid = $request->user()->id;
        $responded = (bool) ($v['responded'] ?? false);
        CsLead::create([
            'channel' => $v['channel'], 'inbound_at' => $v['inbound_at'], 'handled_by' => $uid,
            'first_response_at' => $responded ? $v['first_response_at'] : null, 'first_response_by' => $responded ? $uid : null,
        ]);

        return back()->with('success', 'Prospek dicatat.');
    }

    /** Respons pertama hanya bisa dicatat sekali; pelaksananya = pengguna yang login. */
    public function respond(Request $request, CsLead $lead)
    {
        $v = $request->validate(['first_response_at' => 'required|date|before_or_equal:'.now()->addMinutes(5)->toDateTimeString()]);
        if ($lead->first_response_at) {
            throw ValidationException::withMessages(['first_response_at' => 'Respons pertama sudah tercatat.']);
        }
        if ($lead->inbound_at && Carbon::parse($v['first_response_at'])->lt($lead->inbound_at)) {
            throw ValidationException::withMessages(['first_response_at' => 'Waktu respons tidak boleh sebelum pesan masuk.']);
        }
        $lead->update(['first_response_at' => $v['first_response_at'], 'first_response_by' => $request->user()->id, 'handled_by' => $lead->handled_by ?? $request->user()->id]);

        return back()->with('success', 'Respons pertama dicatat.');
    }

    /** Oper ke CS lain: PIC berpindah; konversi nanti dihitung SEKALI untuk PIC terakhir. */
    public function handoff(Request $request, CsLead $lead)
    {
        $v = $request->validate(['to' => 'required|exists:users,id']);
        abort_if($lead->status !== 'terbuka', 422, 'Hanya prospek terbuka yang bisa dioper.');
        if ((int) $v['to'] !== $lead->handled_by) {
            $lead->update(['handoff_from' => $lead->handled_by, 'handled_by' => $v['to']]);
        }

        return back()->with('success', 'Prospek dioper.');
    }

    public function status(Request $request, CsLead $lead)
    {
        $v = $request->validate(['status' => 'required|in:terbuka,terkonversi,gugur,dibatalkan', 'rental_number' => 'nullable|required_if:status,terkonversi|string']);

        DB::transaction(function () use ($v, $lead) {
            $rentalId = null;
            if ($v['status'] === 'terkonversi') {
                $rental = Rental::where('number', trim($v['rental_number']))->first();
                if (! $rental || $rental->status === 'batal') {
                    throw ValidationException::withMessages(['rental_number' => 'Nomor invoice tidak ditemukan atau sudah batal.']);
                }
                if (CsLead::where('converted_rental_id', $rental->id)->where('id', '!=', $lead->id)->where('status', 'terkonversi')->exists()) {
                    throw ValidationException::withMessages(['rental_number' => 'Invoice ini sudah tercatat sebagai konversi prospek lain (cegah hitung ganda).']);
                }
                $rentalId = $rental->id;
            }
            $lead->update(['status' => $v['status'], 'converted_rental_id' => $rentalId]);
        });

        return back()->with('success', 'Status prospek diperbarui.');
    }
}
