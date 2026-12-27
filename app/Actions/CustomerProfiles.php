<?php

namespace App\Actions;

use App\Models\Trip;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class CustomerProfiles
{
    /** @return Collection<int, array<string, mixed>> */
    public function summaries(User $user): Collection
    {
        $canSeePayments = $this->canSeePayments($user);

        return $this->tripsFor($user)
            ->where('stage', 'completed')
            ->get()
            ->groupBy(fn (Trip $trip): string => implode(':', $this->identity($trip)))
            ->map(fn (Collection $completed): array => $this->summary($completed, $this->payments($completed), $canSeePayments))
            ->sortByDesc('last_departure')
            ->values();
    }

    /** @return array<string, mixed> */
    public function profile(User $user, Trip $trip): array
    {
        $canSeePayments = $this->canSeePayments($user);
        $query = $this->tripsFor($user)->addSelect(['history', 'travelers']);
        [$column, $value] = $this->identity($trip);

        if ($column === 'id') {
            $query->whereKey($value);
        } else {
            $query->whereRaw('LOWER(TRIM('.$column.')) = ?', [$value]);
            if ($column === 'phone') {
                $query->where(fn (Builder $trips): Builder => $trips->whereNull('email')->orWhereRaw("TRIM(email) = ''"));
            }
        }

        $trips = $query->get()->filter(fn (Trip $file): bool => $this->identity($file) === [$column, $value]);
        $completed = $trips->where('stage', 'completed')->values();
        abort_unless($completed->contains('id', $trip->id), 404);
        $open = $trips->reject(fn (Trip $file): bool => in_array($file->stage, ['completed', 'lost'], true))->values();
        $payments = $this->payments($completed);
        $firstTrip = $completed->first();
        $canSeePassportNumbers = $user->can('trips.file.download_passport');

        return [
            'customer' => $this->summary($completed, $payments, $canSeePayments),
            'since' => $this->closedOn($firstTrip) ?? $firstTrip->departure,
            'confirmedTrips' => $completed->reverse()->values()->map(fn (Trip $file): array => [
                ...$this->tripRow($file),
                'price_cents' => $file->price_cents,
                'paid_cents' => (int) collect($file->payments ?? [])->where('status', 'confirmed')->sum('amount_cents'),
                'closed_on' => $this->closedOn($file),
                'departure' => $file->departure,
                'adults' => $file->adults,
                'children' => $file->children,
            ]),
            'openTrips' => $open->reverse()->values()->map($this->tripRow(...)),
            'payments' => $canSeePayments ? $payments->reverse()->values() : null,
            'companions' => $completed->flatMap(fn (Trip $file): array => $file->travelers ?? [])
                ->filter(fn (array $traveler): bool => filled($traveler['name'] ?? null))
                ->keyBy(fn (array $traveler): string => mb_strtolower(trim($traveler['name'])))
                ->map(fn (array $traveler): array => [
                    'name' => $traveler['name'],
                    'passport_number' => $canSeePassportNumbers ? ($traveler['passport_number'] ?? null) : null,
                ])->values(),
            'history' => $trips->flatMap(fn (Trip $file): array => array_map(fn (array $entry): array => [
                'trip' => $file->order_code ?? 'L-'.$file->id,
                'at' => $entry['at'] ?? null,
                'by' => $entry['by'] ?? null,
                'message' => $entry['message'] ?? null,
                'is_followup' => isset($entry['followup']),
            ], $file->history ?? []))->sortByDesc('at')->values(),
        ];
    }

    private function tripsFor(User $user): Builder
    {
        return Trip::with('owner:id,name')
            ->select(['id', 'owner_id', 'name', 'email', 'phone', 'country', 'language', 'order_code', 'customer_code', 'stage', 'arrival', 'departure', 'destination', 'interest', 'adults', 'children', 'price_cents', 'payments'])
            ->when($user->workflowRole() === 'rep', fn (Builder $trips): Builder => $trips->where('owner_id', $user->id))
            ->when($user->workflowRole() === 'reservation', function (Builder $trips) use ($user): void {
                $trips->where(function (Builder $files) use ($user): void {
                    $files->whereNotNull('order_code');
                    if ($user->can('seeCost')) {
                        $files->orWhereJsonLength('travelers', '>', 0);
                    }
                });
            })
            ->orderBy('arrival')
            ->orderBy('id');
    }

    /** @return array{string, string} */
    private function identity(Trip $trip): array
    {
        foreach (['email', 'phone'] as $field) {
            $contact = mb_strtolower(trim((string) $trip->{$field}));
            if ($contact !== '') {
                return [$field, $contact];
            }
        }

        return ['id', (string) $trip->id];
    }

    /** @return array<string, mixed> */
    private function summary(Collection $completed, Collection $payments, bool $canSeePayments): array
    {
        $lastTrip = $completed->last();
        $datedPayments = $payments->whereNotNull('days_late');
        $late = $datedPayments->where('days_late', '>', 0);

        return [
            'id' => $lastTrip->id,
            'name' => $lastTrip->name,
            'email' => $lastTrip->email,
            'phone' => $lastTrip->phone,
            'country' => $lastTrip->country,
            'language' => $lastTrip->language,
            'code' => $completed->pluck('customer_code')->first(fn (?string $code): bool => filled($code)),
            'trip_count' => $completed->count(),
            'total_paid_cents' => (int) $payments->sum('amount_cents'),
            'last_arrival' => $lastTrip->arrival,
            'last_departure' => $lastTrip->departure,
            'last_interest' => $lastTrip->interest,
            'owners' => $completed->pluck('owner.name')->filter()->unique()->values(),
            'timing' => $canSeePayments ? [
                'on_time' => $datedPayments->count() - $late->count(),
                'dated_payments' => $datedPayments->count(),
                'late_payments' => $late->count(),
                'average_late_days' => (int) round($late->avg('days_late') ?? 0),
            ] : null,
        ];
    }

    /** @return Collection<int, array<string, mixed>> */
    private function payments(Collection $completed): Collection
    {
        return $completed->flatMap(fn (Trip $trip): Collection => collect($trip->payments ?? [])
            ->where('status', 'confirmed')
            ->map(function (array $payment) use ($trip): array {
                $due = $payment['due'] ?? null;
                $paid = $payment['confirmed_at'] ?? null;
                $daysLate = $due && $paid
                    ? (int) Carbon::parse($due, 'UTC')->diffInDays(Carbon::parse(substr($paid, 0, 10), 'UTC'), false)
                    : null;

                return [
                    'order_code' => $trip->order_code ?? 'L-'.$trip->id,
                    'label' => $payment['label'] ?? null,
                    'amount_cents' => (int) ($payment['amount_cents'] ?? 0),
                    'due' => $due,
                    'paid_on' => $paid,
                    'days_late' => $daysLate,
                ];
            }));
    }

    /** @return array<string, mixed> */
    private function tripRow(Trip $trip): array
    {
        return [
            'id' => $trip->id,
            'order_code' => $trip->order_code,
            'interest' => $trip->interest,
            'destination' => $trip->destination,
            'arrival' => $trip->arrival,
            'stage' => $trip->stage,
            'owner' => $trip->owner?->name,
        ];
    }

    private function closedOn(Trip $trip): ?string
    {
        $event = Arr::last($trip->history ?? [], fn (array $entry): bool => ($entry['message'] ?? null) === 'Close completed.');

        return $event['at'] ?? null;
    }

    private function canSeePayments(User $user): bool
    {
        return $user->canAny(['trips.payments.view', 'trips.payments.view_plan']);
    }
}
