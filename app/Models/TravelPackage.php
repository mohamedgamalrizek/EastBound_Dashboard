<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TravelPackage extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['rates' => 'array', 'supplements' => 'array', 'active' => 'boolean'];
    }
}
