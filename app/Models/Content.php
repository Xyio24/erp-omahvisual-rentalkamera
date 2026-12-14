<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Content extends Model
{
    public const PLATFORMS = ['instagram' => 'Instagram', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'facebook' => 'Facebook', 'whatsapp' => 'WhatsApp Story/Channel', 'lainnya' => 'Lainnya'];

    public const FORMATS = ['feed' => 'Feed', 'carousel' => 'Carousel', 'reels' => 'Reels / Video pendek', 'story' => 'Story', 'video' => 'Video panjang', 'live' => 'Live'];

    public const PILLARS = [
        'edukasi' => 'Edukasi / tips', 'promo' => 'Promo / hard selling', 'showcase' => 'Showcase alat & hasil',
        'testimoni' => 'Testimoni customer', 'bts' => 'Behind the scene', 'hiburan' => 'Hiburan / trend',
    ];

    public const STATUSES = ['ide' => 'Ide', 'produksi' => 'Produksi', 'terjadwal' => 'Terjadwal', 'terbit' => 'Terbit', 'batal' => 'Batal'];

    public const BADGES = ['ide' => 'badge-gray', 'produksi' => 'badge-amber', 'terjadwal' => 'badge-blue', 'terbit' => 'badge-green', 'batal' => 'badge-red'];

    protected $attributes = ['status' => 'ide', 'reach' => 0, 'views' => 0, 'likes' => 0, 'comments' => 0, 'shares' => 0, 'saves' => 0, 'leads' => 0];

    protected $fillable = [
        'title', 'platform', 'format', 'pillar', 'campaign_id', 'pic_id', 'planned_at', 'published_at', 'status',
        'link', 'brief', 'reach', 'views', 'likes', 'comments', 'shares', 'saves', 'leads',
    ];

    protected function casts(): array
    {
        return ['planned_at' => 'date', 'published_at' => 'date'];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_id');
    }

    public function engagements(): int
    {
        return (int) ($this->likes + $this->comments + $this->shares + $this->saves);
    }

    /** Engagement rate (%) = interaksi / reach. */
    public function engagementRate(): ?float
    {
        return $this->reach > 0 ? round($this->engagements() / $this->reach * 100, 2) : null;
    }
}
