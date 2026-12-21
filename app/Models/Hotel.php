<?php

namespace App\Models;

use Database\Factories\HotelFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Hotel extends Model
{
    public const ROOM_TYPES = [
        ['name' => 'Single', 'capacity' => 1],
        ['name' => 'Double', 'capacity' => 2],
        ['name' => 'Triple', 'capacity' => 3],
    ];

    /** @use HasFactory<HotelFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['room_categories' => 'array', 'room_types' => 'array', 'rate_periods' => 'array', 'supplements' => 'array'];
    }
}
