<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Trip extends Model
{
    use HasFactory, SoftDeletes;

    protected $hidden = ['api_request_key', 'api_request_hash'];

    protected function casts(): array
    {
        return ['travelers' => 'array', 'itinerary' => 'array', 'program' => 'array', 'payments' => 'array', 'history' => 'array', 'price_cents' => 'integer'];
    }

    public function canMoveToLeadTrash(): bool
    {
        return ! $this->order_code && ! $this->invoice_code && ! $this->customer_code
            && in_array($this->stage, ['new', 'quotation', 'changes', 'pending_approval', 'approved', 'lost'], true)
            && ! collect($this->payments ?? [])->contains(fn (array $payment): bool => in_array($payment['status'] ?? null, ['uploaded', 'confirmed'], true))
            && ! collect($this->program ?? [])->contains('status', 'booked');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @param array<string, mixed> $details */
    public function record(User $user, string $message, array $details = []): void
    {
        $this->history = [...($this->history ?? []), ['at' => now()->toIso8601String(), 'by' => $user->name, 'message' => $message, ...$details]];
    }
}
