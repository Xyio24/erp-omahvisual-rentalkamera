<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerInteraction;
use App\Services\CustomerAnalytics;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class CrmController extends Controller
{
    public function index(Request $request, CustomerAnalytics $analytics)
    {
        $customers = $analytics->all()
            ->when($request->q, fn ($c, $s) => $c->filter(fn ($x) => str_contains(mb_strtolower($x->name.' '.$x->phone.' '.$x->instagram.' '.$x->tags), mb_strtolower($s))))
            ->when($request->segment, fn ($c, $s) => $c->where('segment_key', $s))
            ->when($request->tier, fn ($c, $t) => $t === 'none' ? $c->filter(fn ($x) => ! $x->tier) : $c->filter(fn ($x) => $x->tier?->id == $t))
            ->when($request->source, fn ($c, $s) => $c->where('source', $s === '-' ? null : $s));

        $sort = $request->input('sort', 'spent');
        $customers = match ($sort) {
            'recent' => $customers->sortBy(fn ($c) => $c->recency_days ?? PHP_INT_MAX),
            'count' => $customers->sortByDesc('rental_count'),
            'name' => $customers->sortBy('name'),
            default => $customers->sortByDesc('total_spent'),
        };

        if ($request->export) {
            return $this->export($customers);
        }

        $page = LengthAwarePaginator::resolveCurrentPage();
        $paginator = new LengthAwarePaginator($customers->forPage($page, 50)->values(), $customers->count(), 50, $page,
            ['path' => $request->url(), 'query' => $request->query()]);

        return view('marketing.crm', [
            'title' => 'CRM Customer', 'customers' => $paginator, 'total' => $customers->count(),
            'totalSpent' => $customers->sum('total_spent'), 'tiers' => $analytics->tiers(),
        ]);
    }

    /** Ekspor daftar (mis. untuk broadcast WA) ke CSV. */
    private function export($customers)
    {
        return response()->streamDownload(function () use ($customers) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Nama', 'Telepon', 'Instagram', 'Segmen', 'Tier', 'Jumlah sewa', 'Total belanja', 'Sewa terakhir', 'Sumber']);
            foreach ($customers as $c) {
                fputcsv($out, [$c->name, $c->phone, $c->instagram, CustomerAnalytics::SEGMENTS[$c->segment_key]['label'], $c->tier?->name,
                    $c->rental_count, (float) $c->total_spent, $c->last_rental_at ? substr($c->last_rental_at, 0, 10) : '', Customer::SOURCES[$c->source] ?? '']);
            }
            fclose($out);
        }, 'crm-customer-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function storeInteraction(Request $request, Customer $customer)
    {
        $data = $request->validate([
            'channel' => 'required|in:'.implode(',', array_keys(CustomerInteraction::CHANNELS)),
            'purpose' => 'required|in:'.implode(',', array_keys(CustomerInteraction::PURPOSES)),
            'note' => 'nullable|string|max:1000',
            'interacted_at' => 'nullable|date',
            'follow_up_date' => 'nullable|date',
            'follow_up_title' => 'nullable|string|max:255',
            'reminder_id' => 'nullable|exists:reminders,id',
        ]);
        $customer->interactions()->create([
            'channel' => $data['channel'], 'purpose' => $data['purpose'], 'note' => $data['note'] ?? null,
            'interacted_at' => $data['interacted_at'] ?? now(), 'user_id' => auth()->id(),
        ]);
        if (! empty($data['follow_up_date'])) {
            $customer->reminders()->create([
                'title' => ($data['follow_up_title'] ?? null) ?: 'Follow-up '.$customer->name, 'due_date' => $data['follow_up_date'],
                'created_by' => auth()->id(), 'assigned_to' => auth()->id(),
            ]);
        }
        if (! empty($data['reminder_id'])) {
            \App\Models\Reminder::whereKey($data['reminder_id'])->update(['is_done' => true, 'done_at' => now()]);
        }

        return back()->with('success', 'Kontak dengan '.$customer->name.' dicatat.');
    }

    public function destroyInteraction(CustomerInteraction $interaction)
    {
        $interaction->delete();

        return back()->with('success', 'Catatan kontak dihapus.');
    }
}
