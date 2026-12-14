<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\Reminder;
use App\Models\User;
use App\Services\MarketingService;
use Illuminate\Http\Request;

class ReminderController extends Controller
{
    public function index(Request $request, MarketingService $service)
    {
        $days = (int) $request->input('days', 7);

        return view('marketing.reminders', [
            'title' => 'Pengingat & Follow-up', 'days' => $days, 'r' => $service->reminders($days),
            'users' => User::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => 'required|string|max:255', 'note' => 'nullable|string', 'due_date' => 'required|date',
            'customer_id' => 'nullable|exists:customers,id', 'assigned_to' => 'nullable|exists:users,id',
        ]);
        Reminder::create($data + ['created_by' => auth()->id()]);

        return back()->with('success', 'Pengingat ditambahkan.');
    }

    public function done(Reminder $reminder)
    {
        $reminder->update(['is_done' => true, 'done_at' => now()]);

        return back()->with('success', 'Pengingat ditandai selesai.');
    }

    public function destroy(Reminder $reminder)
    {
        $reminder->delete();

        return back()->with('success', 'Pengingat dihapus.');
    }
}
