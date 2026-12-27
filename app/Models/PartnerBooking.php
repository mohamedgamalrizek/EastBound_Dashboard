<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartnerBooking extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['payments' => 'array', 'travelers' => 'array', 'tailor_made' => 'array', 'price_lines' => 'array', 'snapshot' => 'array', 'history' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id')->withTrashed();
    }

    public function receivedCents(): int
    {
        return $this->payments ? (int) collect($this->payments)->sum('amount_cents') : ($this->paid_at ? (int) $this->total_cents : 0);
    }
}
