<?php

namespace App\Http\Controllers;

use App\Services\RentalPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Kebijakan transaksi rental (denda, jaminan, syarat & ketentuan). Khusus Owner. */
class RentalPolicyController extends Controller
{
    public function edit(RentalPolicy $policy): View
    {
        return view('rental-policy.edit', ['title' => 'Kebijakan Transaksi', 'values' => $policy->all(), 'fields' => RentalPolicy::FIELDS]);
    }

    public function update(Request $request, RentalPolicy $policy): RedirectResponse
    {
        $v = $request->validate([
            'policy_late_grace_minutes' => 'required|integer|min:0|max:1440',
            'policy_late_round_to' => 'required|integer|min:1',
            'policy_default_guarantee' => 'nullable|string|max:255',
            'policy_terms' => 'nullable|string|max:5000',
            'policy_online_payment_hours' => 'required|integer|min:1|max:168',
            'policy_online_min_dp_percent' => 'required|integer|min:0|max:100',
            'policy_online_min_lead_hours' => 'required|integer|min:0|max:720',
            'policy_bank_info' => 'nullable|string|max:1000',
            'policy_whatsapp' => 'nullable|string|max:30',
        ]);
        $v['policy_online_enabled'] = $request->boolean('policy_online_enabled') ? 1 : 0;
        $policy->save($v);

        return back()->with('success', 'Kebijakan transaksi disimpan.');
    }
}
