<?php

namespace App\Actions;

use App\Models\PartnerBooking;
use App\Models\Trip;
use App\Models\User;
use App\Notifications\WorkflowNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class NotificationAccess
{
    public const AUDIENCES = ['trip', 'approval', 'payment', 'reservation', 'vendor_payment', 'booking', 'booking_reservation', 'booking_payment', 'packages', 'partners', 'vendors', 'expenses', 'hotels', 'websites', 'users', 'roles', 'settings'];

    public function allows(User $user, string $audience): bool
    {
        if (! $user->active || ! $user->accessRole) {
            return false;
        }
        $role = $user->workflowRole();
        $permissions = $user->accessPermissions();
        $has = fn (array $abilities): bool => (bool) array_intersect($abilities, $permissions);
        $tripRole = in_array($role, ['rep', 'manager', 'gm', 'accounting', 'reservation', 'ceo'], true);

        return match ($audience) {
            'trip' => in_array($role, ['rep', 'manager', 'gm', 'ceo'], true) && $has(['editProgram', 'assign', 'approve', 'seePlan']),
            'approval' => in_array($role, ['rep', 'manager', 'gm', 'ceo'], true) && $has(['approve', 'seePlan']),
            'payment' => $tripRole && $has(['seePlan', 'confirmPay', 'seeAcc']),
            'reservation' => $tripRole && $has(['book', 'seeCost', 'seePlan']),
            'vendor_payment' => $tripRole && $has(['payVendor', 'seeAcc']),
            'booking', 'booking_reservation', 'booking_payment' => $role === 'b2b' || $has(['b2b']) || $role === 'ceo'
                || ($audience !== 'booking' && in_array($role, ['reservation', 'gm'], true) && $has(['book', 'seeCost']))
                || ($audience === 'booking_payment' && $has(['seeAcc'])),
            'packages' => $has(['b2b']) || $role === 'ceo',
            'partners' => $has(['b2b']) || $role === 'ceo',
            'vendors' => in_array($role, ['accounting', 'reservation', 'gm', 'ceo'], true) && $has(['editVendors', 'seeAcc', 'seeCost']),
            'expenses' => $has(['seeAcc']),
            'hotels' => $tripRole && $has(['editHotels', 'seeCost']),
            'websites' => in_array($role, ['gm', 'ceo'], true) && ($has(['editSources']) || $role === 'ceo'),
            'users', 'roles' => $has(['manageUsers']),
            'settings' => $has(['manageSettings']) || $role === 'ceo',
            default => false,
        };
    }

    public function receives(User $user, string $audience, Model $subject): bool
    {
        if (! $this->allows($user, $audience)) {
            return false;
        }
        if ($subject instanceof Trip) {
            return ($user->workflowRole() !== 'rep' || (int) $subject->owner_id === $user->id)
                && ($user->workflowRole() !== 'reservation' || (bool) $subject->order_code || ($user->can('seeCost') && ! empty($subject->travelers)));
        }
        if ($subject instanceof PartnerBooking) {
            return ($user->workflowRole() !== 'b2b' || (int) $subject->user_id === $user->id)
                && ($user->workflowRole() !== 'b2bsales' || (int) $subject->owner_id === $user->id)
                && (! in_array($user->workflowRole(), ['reservation'], true) || in_array($subject->status, ['Reservation', 'Approved', 'Rejected'], true))
                && ($user->workflowRole() !== 'accounting' || $subject->status === 'Approved');
        }

        return true;
    }

    public function visible(User $user): MorphMany
    {
        $audiences = array_values(array_filter(self::AUDIENCES, fn (string $audience): bool => $this->allows($user, $audience)));
        $trips = Trip::query()->select('id');
        if ($user->workflowRole() === 'rep') {
            $trips->where('owner_id', $user->id);
        }
        if ($user->workflowRole() === 'reservation') {
            $trips->where(function (Builder $query) use ($user): void {
                $query->whereNotNull('order_code');
                if ($user->can('seeCost')) {
                    $query->orWhereJsonLength('travelers', '>', 0);
                }
            });
        }
        $bookings = PartnerBooking::query()->select('id');
        if ($user->workflowRole() === 'b2b') {
            $bookings->where('user_id', $user->id);
        }
        if ($user->workflowRole() === 'b2bsales') {
            $bookings->where('owner_id', $user->id);
        }
        if ($user->workflowRole() === 'accounting') {
            $bookings->where('status', 'Approved');
        }
        if ($user->workflowRole() === 'reservation') {
            $bookings->whereIn('status', ['Reservation', 'Approved', 'Rejected']);
        }

        return $user->notifications()->where('type', WorkflowNotification::class)->whereIn('data->audience', $audiences)
            ->where(function (Builder $query) use ($trips, $bookings): void {
                $query->where(fn (Builder $q) => $q->where('data->resource', 'trip')->whereIn('data->subject_id', $trips))
                    ->orWhere(fn (Builder $q) => $q->where('data->resource', 'booking')->whereIn('data->subject_id', $bookings))
                    ->orWhereNotIn('data->resource', ['trip', 'booking']);
            });
    }

    public function url(User $user, array $data): string
    {
        return match ($data['resource']) {
            'trip' => route('trips.show', $data['subject_id'], false),
            'booking' => route('b2b.index', ['view' => match ($user->workflowRole()) {
                'reservation' => 'reservation', 'accounting' => 'collections', default => 'bookings',
            }, 'booking' => $data['subject_id']], false),
            'packages', 'partners' => route('b2b.index', ['view' => $data['resource']], false),
            'vendors', 'expenses' => route('accounting.index', ['view' => $data['resource']], false),
            'hotels' => route('hotels.index', [], false),
            'websites' => route('insights.index', ['view' => 'requests'], false),
            'users' => route('users.index', [], false),
            'roles' => route('roles.index', [], false),
            'settings' => route('system-settings.index', [], false),
        };
    }
}
