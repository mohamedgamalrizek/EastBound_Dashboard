<?php

namespace App\Observers;

use App\Actions\NotificationAccess;
use App\Models\AccessRole;
use App\Models\CompanyExpense;
use App\Models\Hotel;
use App\Models\PartnerBooking;
use App\Models\SystemSetting;
use App\Models\TravelPackage;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorTransaction;
use App\Models\Website;
use App\Notifications\WorkflowNotification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class WorkflowObserver
{
    public function created(Model $model): void
    {
        $this->publish($model, 'created');
    }

    public function updated(Model $model): void
    {
        if (! array_diff(array_keys($model->getChanges()), ['updated_at', 'remember_token', 'email_verified_at', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at'])) {
            return;
        }
        $this->publish($model, 'updated');
    }

    public function deleted(Model $model): void
    {
        $this->publish($model, 'deleted');
    }

    private function publish(Model $model, string $change): void
    {
        if (! Schema::hasTable('notifications')) {
            return;
        }
        $events = $this->events($model, $change);
        if (! $events) {
            return;
        }
        $access = app(NotificationAccess::class);
        $actor = auth()->user();
        User::with('accessRole')->where('active', true)->whereKeyNot($actor?->id ?? 0)->chunkById(100, function (Collection $users) use ($model, $events, $access, $actor): void {
            foreach ($users as $user) {
                foreach ($events as $event) {
                    if (! $access->receives($user, $event['audience'], $model)) {
                        continue;
                    }
                    $user->notify(new WorkflowNotification([...$event, 'subject_id' => $model->getKey(), 'actor' => $actor?->name ?? 'System', 'actor_id' => $actor?->id]));
                }
            }
        });
    }

    private function event(string $resource, string $audience, string $category, string $title, string $body, string $tone = 'info'): array
    {
        return compact('resource', 'audience', 'category', 'title', 'body', 'tone');
    }

    private function events(Model $model, string $change): array
    {
        if ($model instanceof Trip) {
            return $this->tripEvents($model, $change);
        }
        if ($model instanceof PartnerBooking) {
            return $this->bookingEvents($model, $change);
        }
        $label = match (true) {
            $model instanceof User => 'User account', $model instanceof AccessRole => 'Role & permissions',
            $model instanceof SystemSetting => $model->wasChanged('mail_settings') ? 'Mail server settings' : ($model->wasChanged('lead_api_key_version') ? 'Lead API key' : 'System settings'),
            $model instanceof TravelPackage => 'B2B package', $model instanceof Vendor => 'Vendor',
            $model instanceof VendorTransaction => 'Vendor transaction', $model instanceof CompanyExpense => 'Company expense',
            $model instanceof Hotel => 'Hotel', $model instanceof Website => 'Lead source', default => null,
        };
        if (! $label) {
            return [];
        }
        $resource = match (true) {
            $model instanceof User => $model->workflowRole() === 'b2b' ? 'partners' : 'users',
            $model instanceof AccessRole => 'roles', $model instanceof SystemSetting => 'settings',
            $model instanceof TravelPackage => 'packages', $model instanceof Vendor, $model instanceof VendorTransaction => 'vendors',
            $model instanceof CompanyExpense => 'expenses', $model instanceof Hotel => 'hotels', default => 'websites',
        };
        $category = match ($resource) {
            'users', 'roles' => 'access', 'settings' => 'system', 'vendors', 'expenses' => 'finance', 'packages', 'partners' => 'b2b', default => 'operations',
        };
        $audience = $model instanceof VendorTransaction ? 'expenses' : $resource;

        return [$this->event($resource, $audience, $category, $label.' '.$change, 'Record #'.$model->getKey().($model->name ? ' · '.$model->name : '').' — '.$change.'.', $change === 'deleted' ? 'warning' : 'info')];
    }

    private function tripEvents(Trip $trip, string $change): array
    {
        $body = 'Lead #'.$trip->id.' · '.$trip->name;
        if ($change === 'created') {
            return [$this->event('trip', 'trip', 'leads', 'New lead received', $body.($trip->owner_id ? ' — assigned to sales.' : ' — waiting for assignment.'))];
        }
        if ($change === 'deleted') {
            return [];
        }
        $events = [];
        if ($trip->wasChanged('owner_id')) {
            $events[] = $this->event('trip', 'trip', 'leads', 'Lead assignment changed', $body.' — review ownership and next steps.', 'action');
        }
        if ($trip->wasChanged('stage')) {
            [$audience, $category, $title, $tone] = match ($trip->stage) {
                'quotation' => ['trip', 'sales', 'Quotation prepared', 'info'],
                'pending_approval' => ['approval', 'sales', 'Quotation awaiting approval', 'action'],
                'approved' => ['trip', 'sales', 'Quotation approved', 'success'],
                'changes' => ['trip', 'sales', 'Quotation returned for changes', 'warning'],
                'accepted' => ['payment', 'finance', 'Client accepted · payment plan ready', 'success'],
                'sales_order' => ['reservation', 'operations', 'Sales order ready for reservations', 'action'],
                'booked' => ['reservation', 'operations', 'All services booked', 'success'],
                'completed' => ['reservation', 'operations', 'Trip completed', 'success'],
                default => ['trip', 'leads', 'Lead stage updated', 'info'],
            };
            $events[] = $this->event('trip', $audience, $category, $title, $body, $tone);
        }
        $action = request()->routeIs('trips.update') ? request()->input('action') : null;
        $details = match ($action) {
            'upload' => ['payment', 'finance', 'Payment proof awaiting verification', 'action'],
            'confirm' => ['payment', 'finance', 'Customer payment confirmed', 'success'],
            'reject' => ['payment', 'finance', 'Payment proof rejected', 'warning'],
            'plan' => ['payment', 'finance', 'Payment schedule updated', 'info'],
            'book' => ['reservation', 'operations', 'Service booking confirmed', 'success'],
            'pay' => ['vendor_payment', 'finance', 'Vendor installment paid', 'success'],
            'installments' => ['vendor_payment', 'finance', 'Vendor payment schedule updated', 'info'],
            'travelers', 'passport' => ['reservation', 'operations', 'Traveler details updated', 'info'],
            'verify' => ['reservation', 'operations', 'Traveler verification updated', 'info'],
            'requirements' => ['trip', 'leads', 'Trip requirements updated', 'info'],
            'followup' => ['trip', 'leads', 'New lead follow-up', 'info'],
            'save' => $trip->wasChanged('stage') ? null : ['trip', 'sales', 'Quotation updated', 'info'],
            default => null,
        };
        if ($details) {
            [$audience, $category, $title, $tone] = $details;
            $events[] = $this->event('trip', $audience, $category, $title, $body, $tone);
        } elseif (! $events) {
            $audience = $trip->wasChanged('payments') ? 'payment' : 'trip';
            $events[] = $this->event('trip', $audience, $audience === 'payment' ? 'finance' : 'leads', $audience === 'payment' ? 'Customer payments updated' : 'Lead details updated', $body);
        }

        return $events;
    }

    private function bookingEvents(PartnerBooking $booking, string $change): array
    {
        if ($change === 'deleted') {
            return [];
        }
        $body = 'B2B booking #'.$booking->id;
        if ($change === 'created') {
            return [$this->event('booking', 'booking', 'b2b', $booking->tailor_made ? 'New tailor-made request' : 'New B2B booking', $body.' — waiting for sales review.', 'action')];
        }
        $events = [];
        if ($booking->wasChanged('status')) {
            [$audience, $title, $tone] = match ($booking->status) {
                'Reservation' => ['booking_reservation', 'B2B reservation check required', 'action'],
                'Approved' => ['booking_payment', 'B2B booking confirmed · invoice ready', 'success'],
                'Rejected' => ['booking_reservation', 'B2B booking rejected', 'warning'],
                default => ['booking', 'B2B booking status updated', 'info'],
            };
            $events[] = $this->event('booking', $audience, 'b2b', $title, $body, $tone);
        }
        if ($booking->wasChanged('payments')) {
            $events[] = $this->event('booking', 'booking_payment', 'finance', $booking->paid_at ? 'B2B booking fully paid' : 'B2B payment received', $body, 'success');
        }
        if (! $events) {
            $events[] = $this->event('booking', 'booking', 'b2b', $booking->wasChanged('owner_id') ? 'B2B sales assignment changed' : 'B2B booking updated', $body);
        }

        return $events;
    }
}
