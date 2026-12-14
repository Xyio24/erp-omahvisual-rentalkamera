@extends('layouts.app')
@section('content')
<form method="POST" action="{{ $rental->exists ? route('rentals.update', $rental) : route('rentals.store') }}" id="rental-form" class="space-y-4">
    @csrf @if ($rental->exists) @method('PUT') @endif
    <div class="card card-body grid grid-cols-1 md:grid-cols-4 gap-4">
        <div class="md:col-span-2 relative">
            <label class="label">Customer</label>
            @php $cust = $rental->customer ?? ($rental->customer_id ? \App\Models\Customer::find($rental->customer_id) : null); @endphp
            <input type="hidden" name="customer_id" id="customer_id" value="{{ old('customer_id', $cust?->id) }}">
            <input id="customer_search" class="input" autocomplete="off" placeholder="Ketik nama / no. telp…" value="{{ $cust ? $cust->name.' — '.$cust->phone : '' }}">
            <div id="customer_results" class="absolute z-10 mt-1 w-full card hidden max-h-64 overflow-y-auto"></div>
            <div class="flex items-center justify-between gap-2 mt-1">
                <a href="{{ route('customers.create') }}" target="_blank" class="text-xs text-brand-600">+ Customer baru</a>
                <div id="customer_info" class="text-xs text-slate-600"></div>
            </div>
        </div>
        <div><label class="label">Waktu ambil</label><input type="datetime-local" name="pickup_at" value="{{ old('pickup_at', $rental->pickup_at?->format('Y-m-d\TH:i')) }}" class="input" required></div>
        <div><label class="label">Waktu kembali</label><input type="datetime-local" name="due_at" value="{{ old('due_at', $rental->due_at?->format('Y-m-d\TH:i')) }}" class="input" required></div>
    </div>

    <div class="card">
        <div class="card-body pb-0 flex items-center justify-between">
            <div class="card-title mb-0">Alat yang disewa</div>
            <div class="relative w-96">
                <input id="unit_search" class="input" autocomplete="off" placeholder="+ Tambah alat: ketik nama / kode unit…">
                <div id="unit_results" class="absolute z-10 mt-1 w-full card hidden max-h-72 overflow-y-auto"></div>
            </div>
        </div>
        <div class="overflow-x-auto mt-3">
        <table class="table">
            <thead><tr><th>Unit</th><th>Tarif</th><th class="num">Durasi (x)</th><th class="num">Harga</th><th class="num">Subtotal</th><th></th></tr></thead>
            <tbody id="items"></tbody>
            <tfoot>
                <tr><td colspan="4" class="num font-medium">Subtotal</td><td class="num font-medium" id="subtotal">0</td><td></td></tr>
                <tr><td colspan="4" class="num">
                        <div class="flex items-center justify-end gap-2">
                            <span id="promo_msg" class="text-xs text-slate-500"></span>
                            <input name="promo_code" id="promo_code" value="{{ old('promo_code', $rental->promo?->code) }}" placeholder="Kode promo" class="input w-36 uppercase">
                            <span>Diskon promo</span>
                        </div>
                        @error('promo_code')<div class="text-xs text-rose-600 mt-1">{{ $message }}</div>@enderror
                    </td><td class="num" id="promo_discount">0</td><td></td></tr>
                @php $ps = \App\Services\LoyaltyPointService::settings(); @endphp
                @if ($ps['enabled'])
                <tr><td colspan="4" class="num">
                        <div class="flex items-center justify-end gap-2">
                            <span id="points_info" class="text-xs text-slate-500"></span>
                            <input type="number" name="points_redeemed" id="points_redeemed" min="0" value="{{ old('points_redeemed', $rental->points_redeemed ?: '') }}" placeholder="0" class="input w-28 text-right">
                            <span>Tukar poin</span>
                        </div>
                        @error('points_redeemed')<div class="text-xs text-rose-600 mt-1">{{ $message }}</div>@enderror
                    </td><td class="num" id="points_discount">0</td><td></td></tr>
                @endif
                <tr><td colspan="4" class="num">Diskon manual</td><td class="num"><input type="number" name="discount" id="discount" min="0" value="{{ old('discount', (float) $rental->discount - (float) $rental->promo_discount - (float) $rental->points_discount) }}" class="input text-right w-36 ml-auto"></td><td></td></tr>
                <tr><td colspan="4" class="num font-semibold">Total</td><td class="num font-semibold" id="total">0</td><td></td></tr>
            </tfoot>
        </table>
        </div>
    </div>

    <div class="card card-body grid grid-cols-1 md:grid-cols-2 gap-4">
        <div><label class="label">Jaminan</label><input name="guarantee" value="{{ old('guarantee', $rental->guarantee) }}" class="input" placeholder="KTP / KTM / SIM …"></div>
        <div><label class="label">Catatan</label><input name="notes" value="{{ old('notes', $rental->notes) }}" class="input"></div>
        @if ($errors->has('items') && str_contains($errors->first('items'), 'bentrok'))
            <label class="flex items-center gap-2 text-sm text-rose-700"><input type="checkbox" name="ignore_conflict" value="1"> Tetap simpan walau jadwal bentrok</label>
        @endif
    </div>
    <div class="flex gap-2"><button class="btn-primary">Simpan Booking</button><a href="{{ url()->previous() }}" class="btn-secondary">Batal</a></div>
</form>
@endsection

@push('scripts')
<script>
const RATE = @json(\App\Models\RentalUnit::RATE_TYPES);
const POINTS = @json(\App\Services\LoyaltyPointService::settings());
let pointsBalance = @json($rental->customer_id ? app(\App\Services\LoyaltyPointService::class)->balance($rental->customer_id, $rental->id) : null);
let items = @json(old('items') ? [] : $items);
const fmt = n => new Intl.NumberFormat('id-ID').format(Math.round(n));
const tbody = document.getElementById('items');

function render() {
    tbody.innerHTML = '';
    let sub = 0;
    items.forEach((it, i) => {
        const line = (+it.unit_price || 0) * (+it.quantity || 0);
        sub += line;
        const opts = Object.entries(RATE).map(([k, v]) => `<option value="${k}" ${k === it.rate_type ? 'selected' : ''}>${v}</option>`).join('');
        tbody.insertAdjacentHTML('beforeend', `<tr>
            <td>${it.label}<input type="hidden" name="items[${i}][rental_unit_id]" value="${it.rental_unit_id}"></td>
            <td><select name="items[${i}][rate_type]" data-i="${i}" data-f="rate_type" class="input w-28">${opts}</select></td>
            <td class="num"><input type="number" step="0.5" min="0.5" name="items[${i}][quantity]" value="${it.quantity}" data-i="${i}" data-f="quantity" class="input w-20 text-right"></td>
            <td class="num"><input type="number" min="0" name="items[${i}][unit_price]" value="${it.unit_price}" data-i="${i}" data-f="unit_price" class="input w-32 text-right"></td>
            <td class="num">${fmt(line)}</td>
            <td><button type="button" data-del="${i}" class="text-rose-600 text-xs">Hapus</button></td></tr>`);
    });
    subtotalNow = sub;
    document.getElementById('subtotal').textContent = fmt(sub);
    document.getElementById('promo_discount').textContent = fmt(promoDiscount);
    const ptsInput = document.getElementById('points_redeemed');
    const ptsDiscount = ptsInput ? (+ptsInput.value || 0) * POINTS.value : 0;
    if (ptsInput) document.getElementById('points_discount').textContent = fmt(ptsDiscount);
    document.getElementById('total').textContent = fmt(sub - promoDiscount - ptsDiscount - (+document.getElementById('discount').value || 0));
    schedulePromoCheck();
}

// ===== Kode promo (cek langsung ke server) =====
let subtotalNow = 0, promoDiscount = 0, promoTimer, lastPromoKey = '';
const promoInput = document.getElementById('promo_code'), promoMsg = document.getElementById('promo_msg');
function schedulePromoCheck() {
    clearTimeout(promoTimer);
    promoTimer = setTimeout(checkPromo, 300);
}
async function checkPromo() {
    const code = promoInput.value.trim();
    const date = document.querySelector('[name=pickup_at]').value;
    const key = code + '|' + subtotalNow + '|' + date;
    if (key === lastPromoKey) return;
    lastPromoKey = key;
    if (!code) { promoDiscount = 0; promoMsg.textContent = ''; render(); return; }
    const url = @json(route('api.promos.check')) + '?' + new URLSearchParams({code, subtotal: subtotalNow, date, rental: @json($rental->id ?? '')});
    const res = await (await fetch(url, {headers: {Accept: 'application/json'}})).json();
    promoDiscount = res.ok ? res.discount : 0;
    promoMsg.textContent = res.message;
    promoMsg.className = 'text-xs ' + (res.ok ? 'text-slate-700' : 'text-rose-600 font-medium');
    render();
}
promoInput.addEventListener('input', schedulePromoCheck);
document.querySelector('[name=pickup_at]').addEventListener('change', schedulePromoCheck);

// ===== Info tier loyal customer =====
function showCustomerInfo(d) {
    const box = document.getElementById('customer_info');
    pointsBalance = d ? (d.points ?? 0) : null; showPoints();
    if (!d || !d.rental_count) { box.innerHTML = d ? 'Customer baru — belum pernah sewa' : ''; return; }
    let html = `${d.rental_count}x sewa · ${d.segment ?? ''}`;
    if (d.tier) {
        html += ` · <span class="badge-blue">${d.tier}</span>`;
        if (d.tier_discount > 0) html += ` <button type="button" id="apply_tier" class="underline font-medium">Pakai diskon loyal ${d.tier_discount}%</button>`;
    }
    box.innerHTML = html;
    const btn = document.getElementById('apply_tier');
    if (btn) btn.onclick = () => { document.getElementById('discount').value = Math.round(subtotalNow * d.tier_discount / 100); render(); };
}
tbody.addEventListener('change', e => {
    const i = e.target.dataset.i, f = e.target.dataset.f;
    if (i === undefined) return;
    items[i][f] = e.target.value;
    if (f === 'rate_type') items[i].unit_price = items[i].prices[e.target.value];
    render();
});
tbody.addEventListener('click', e => { if (e.target.dataset.del !== undefined) { items.splice(e.target.dataset.del, 1); render(); } });
document.getElementById('discount').addEventListener('input', render);
document.getElementById('points_redeemed')?.addEventListener('input', render);
function showPoints() {
    const el = document.getElementById('points_info');
    if (!el) return;
    if (pointsBalance === null) { el.textContent = ''; return; }
    el.innerHTML = `Saldo ${fmt(pointsBalance)} poin (1 poin = Rp${fmt(POINTS.value)}, min. ${POINTS.min_redeem})` +
        (pointsBalance >= POINTS.min_redeem ? ` <button type="button" id="use_all_points" class="underline font-medium">Pakai</button>` : '');
    const b = document.getElementById('use_all_points');
    if (b) b.onclick = () => {
        const maxByInvoice = Math.floor(subtotalNow * POINTS.max_percent / 100 / Math.max(1, POINTS.value));
        document.getElementById('points_redeemed').value = Math.min(pointsBalance, maxByInvoice);
        render();
    };
}

function lookup(input, box, url, renderRow, pick) {
    let t;
    input.addEventListener('input', () => {
        clearTimeout(t);
        t = setTimeout(async () => {
            const res = await fetch(url + '?q=' + encodeURIComponent(input.value), {headers: {Accept: 'application/json'}});
            const data = await res.json();
            box.innerHTML = data.map((d, i) => `<div data-i="${i}" class="px-3 py-2 text-sm hover:bg-slate-50 cursor-pointer border-b border-slate-100">${renderRow(d)}</div>`).join('') || '<div class="px-3 py-2 text-sm text-slate-500">Tidak ditemukan</div>';
            box.classList.remove('hidden');
            box.querySelectorAll('[data-i]').forEach(el => el.onclick = () => { pick(data[el.dataset.i]); box.classList.add('hidden'); });
        }, 250);
    });
    document.addEventListener('click', e => { if (!box.contains(e.target) && e.target !== input) box.classList.add('hidden'); });
}
lookup(document.getElementById('unit_search'), document.getElementById('unit_results'), @json(route('api.units.search')),
    d => `${d.label} <span class="text-xs ${d.status === 'tersedia' ? 'text-emerald-600' : 'text-rose-600'}">${d.status}</span> <span class="float-right text-slate-500">${fmt(d.prices['24h'])}</span>`,
    d => { items.push({rental_unit_id: d.id, label: d.label, rate_type: '24h', quantity: 1, unit_price: d.prices['24h'], prices: d.prices}); document.getElementById('unit_search').value = ''; render(); });
lookup(document.getElementById('customer_search'), document.getElementById('customer_results'), @json(route('api.customers.search')),
    d => `${d.name} <span class="text-slate-500">${d.phone ?? ''}</span>${d.tier ? ' <span class="badge-blue">' + d.tier + '</span>' : ''}${d.is_member ? ' <span class="badge-blue">Member</span>' : ''}${d.is_blacklisted ? ' <span class="badge-red">Blacklist</span>' : ''}`,
    d => { document.getElementById('customer_id').value = d.id; document.getElementById('customer_search').value = d.name + ' — ' + (d.phone ?? ''); showCustomerInfo(d); });
render();
showPoints();
</script>
@endpush
