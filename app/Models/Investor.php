<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Investor extends Model
{
    protected $fillable = ['name', 'phone', 'share_percent', 'bank_account', 'notes', 'is_active'];

    protected function casts(): array
    {
        return ['share_percent' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function units(): HasMany
    {
        return $this->hasMany(RentalUnit::class);
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(InvestorSettlement::class);
    }
}
