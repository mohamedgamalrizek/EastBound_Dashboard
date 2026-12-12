<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Trip extends Model
{
    use HasFactory;

    protected $hidden = ['api_request_key', 'api_request_hash'];

    protected function casts(): array
    {
        return ['travelers' => 'array', 'program' => 'array', 'payments' => 'array', 'history' => 'array', 'price_cents' => 'integer'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function record(User $user, string $message): void
    {
        $this->history = [...($this->history ?? []), ['at' => now()->toIso8601String(), 'by' => $user->name, 'message' => $message]];
    }
}
