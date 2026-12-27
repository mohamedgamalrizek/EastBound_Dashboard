<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;

class Trip extends Model
{
    use HasFactory, SoftDeletes;

    public const FOLLOW_UP_STAGES = ['new', 'quotation', 'changes', 'pending_approval', 'approved', 'accepted'];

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
        return $this->belongsTo(User::class, 'owner_id')->withTrashed();
    }

    public function canTrackFollowUps(): bool
    {
        return $this->owner_id !== null && $this->order_code === null
            && in_array($this->stage, self::FOLLOW_UP_STAGES, true);
    }

    public function scopeOpenForFollowUps(Builder $query, User $user): Builder
    {
        return $query->whereNotNull('owner_id')->whereNull('order_code')
            ->whereIn('stage', self::FOLLOW_UP_STAGES)
            ->when($user->workflowRole() === 'rep', fn (Builder $trips): Builder => $trips->where('owner_id', $user->id));
    }

    /** @return array{at: string, by: string, message: string, followup: array{channel?: ?string, outcome?: ?string, next_date?: ?string, next_step?: ?string}}|null */
    public function latestFollowUp(): ?array
    {
        return Arr::last($this->history ?? [], fn (array $entry): bool => isset($entry['followup']));
    }

    /** @param array<string, mixed> $details */
    public function record(User $user, string $message, array $details = []): void
    {
        $this->history = [...($this->history ?? []), ['at' => now()->toIso8601String(), 'by' => $user->name, 'message' => $message, ...$details]];
    }
}
