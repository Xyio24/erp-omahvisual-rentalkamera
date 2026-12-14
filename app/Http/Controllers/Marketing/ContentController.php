<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Content;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class ContentController extends Controller
{
    /** Kalender konten bulanan. */
    public function index(Request $request)
    {
        $month = Carbon::parse($request->input('month', now()->format('Y-m')).'-01');
        $contents = Content::with('pic')
            ->whereBetween('planned_at', [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->when($request->platform, fn ($q, $p) => $q->where('platform', $p))
            ->orderBy('planned_at')->get();

        return view('marketing.contents.index', [
            'title' => 'Kalender Konten', 'month' => $month, 'contents' => $contents,
            'byDay' => $contents->groupBy(fn ($c) => $c->planned_at->day),
        ]);
    }

    /** Rekap performa konten yang sudah terbit. */
    public function performance(Request $request)
    {
        $from = $request->input('from', now()->subMonths(2)->startOfMonth()->toDateString());
        $to = $request->input('to', now()->toDateString());
        $contents = Content::where('status', 'terbit')->whereBetween('published_at', [$from, $to])->orderByDesc('published_at')->get();

        $group = fn ($key, $labels) => $contents->groupBy($key)->map(function ($g, $k) use ($labels) {
            $reach = $g->sum('reach');
            $eng = $g->sum(fn ($c) => $c->engagements());

            return ['label' => $labels[$k] ?? ($k ?: '-'), 'count' => $g->count(), 'reach' => $reach, 'views' => $g->sum('views'),
                'engagements' => $eng, 'er' => $reach ? $eng / $reach * 100 : null, 'leads' => $g->sum('leads')];
        })->sortByDesc('reach');

        return view('marketing.contents.performance', [
            'title' => 'Performa Konten', 'from' => $from, 'to' => $to, 'contents' => $contents,
            'byPlatform' => $group('platform', Content::PLATFORMS), 'byPillar' => $group('pillar', Content::PILLARS),
            'byFormat' => $group('format', Content::FORMATS),
            'top' => $contents->sortByDesc(fn ($c) => $c->engagementRate() ?? 0)->take(5),
        ]);
    }

    public function create(Request $request)
    {
        return view('marketing.contents.form', $this->formData(new Content([
            'planned_at' => $request->date ?: now(), 'platform' => 'instagram', 'format' => 'reels', 'pic_id' => auth()->id(),
        ]), 'Rencana Konten Baru'));
    }

    public function store(Request $request)
    {
        $content = Content::create($this->validated($request));

        return redirect()->route('marketing.contents.index', ['month' => $content->planned_at->format('Y-m')])->with('success', 'Konten disimpan.');
    }

    public function edit(Content $content)
    {
        return view('marketing.contents.form', $this->formData($content, 'Ubah Konten'));
    }

    public function update(Request $request, Content $content)
    {
        $content->update($this->validated($request));

        return redirect()->route('marketing.contents.index', ['month' => $content->planned_at->format('Y-m')])->with('success', 'Konten diperbarui.');
    }

    public function destroy(Content $content)
    {
        $content->delete();

        return back()->with('success', 'Konten dihapus.');
    }

    private function formData(Content $content, string $title): array
    {
        return [
            'title' => $title, 'content' => $content, 'campaigns' => Campaign::orderByDesc('start_date')->get(),
            'users' => User::where('is_active', true)->orderBy('name')->get(),
        ];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'platform' => 'required|in:'.implode(',', array_keys(Content::PLATFORMS)),
            'format' => 'required|in:'.implode(',', array_keys(Content::FORMATS)),
            'pillar' => 'nullable|in:'.implode(',', array_keys(Content::PILLARS)),
            'campaign_id' => 'nullable|exists:campaigns,id', 'pic_id' => 'nullable|exists:users,id',
            'planned_at' => 'required|date', 'published_at' => 'nullable|date',
            'status' => 'required|in:'.implode(',', array_keys(Content::STATUSES)),
            'link' => 'nullable|url|max:255', 'brief' => 'nullable|string',
            'reach' => 'nullable|integer|min:0', 'views' => 'nullable|integer|min:0', 'likes' => 'nullable|integer|min:0',
            'comments' => 'nullable|integer|min:0', 'shares' => 'nullable|integer|min:0', 'saves' => 'nullable|integer|min:0',
            'leads' => 'nullable|integer|min:0',
        ]);
        foreach (['reach', 'views', 'likes', 'comments', 'shares', 'saves', 'leads'] as $f) {
            $data[$f] = (int) ($data[$f] ?? 0);
        }
        if ($data['status'] === 'terbit' && empty($data['published_at'])) {
            $data['published_at'] = $data['planned_at'];
        }

        return $data;
    }
}
