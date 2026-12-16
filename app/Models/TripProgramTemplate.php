<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TripProgramTemplate extends Model
{
    protected $fillable = ['created_by', 'name', 'program'];

    protected function casts(): array
    {
        return ['program' => 'array'];
    }
}
