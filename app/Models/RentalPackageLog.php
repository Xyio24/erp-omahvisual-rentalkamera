<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RentalPackageLog extends Model
{
    protected $fillable = ['rental_package_id', 'date', 'offered', 'taken', 'note', 'user_id'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }
}
