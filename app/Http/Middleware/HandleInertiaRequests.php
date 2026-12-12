<?php

namespace App\Http\Middleware;

use App\Models\AccessRole;
use App\Models\PartnerBooking;
use App\Models\SystemSetting;
use App\Models\Trip;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'system' => SystemSetting::current()->shared((bool) $request->user()),
            'flow' => ['roles' => AccessRole::labels(), 'permissions' => $request->user()?->accessPermissions() ?? [], 'counts' => fn (): array => $this->counts($request)],
            'auth' => [
                'user' => $request->user() ? [...$request->user()->toArray(), 'role_key' => $request->user()->role, 'role' => $request->user()->workflowRole(), 'read_only' => $request->user()->accessRole?->read_only] : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    private function counts(Request $request): array
    {
        $role = $request->user()?->workflowRole() === 'ceo' ? 'gm' : $request->user()?->workflowRole();
        $counts = [];
        if (in_array($role, ['manager', 'gm'], true)) {
            $counts['Assign Leads'] = Trip::whereNull('owner_id')->count();
            $counts['Pending Approval'] = Trip::where('stage', 'pending_approval')->count();
        }
        if (in_array($role, ['reservation', 'gm'], true)) {
            $counts['B2B Reservation check'] = PartnerBooking::where('status', 'Reservation')->count();
            $counts['Reservations Queue'] = Trip::where('stage', 'sales_order')->count();
        }
        if (in_array($role, ['b2bsales', 'b2bmanager', 'gm'], true)) {
            $counts['B2B Bookings'] = PartnerBooking::where('status', 'Pending')->count();
        }
        if (in_array($role, ['accounting', 'gm'], true)) {
            $counts['B2B Collections'] = PartnerBooking::where('status', 'Approved')->whereNull('paid_at')->where('pay_due', '<=', now()->addDays(7)->toDateString())->count();
            $counts['Customer Payments'] = 0;
            $counts['Vendor Bills'] = 0;
            foreach (Trip::select(['payments', 'program'])->where('stage', '!=', 'completed')->cursor() as $trip) {
                $counts['Customer Payments'] += collect($trip->payments ?? [])->where('status', 'uploaded')->count();
                $counts['Vendor Bills'] += collect($trip->program ?? [])->filter(fn (array $line): bool => ($line['status'] ?? '') === 'booked' && collect($line['installments'] ?? [])->contains(fn (array $i): bool => ! $i['paid'] && $i['due'] <= now()->addDays(14)->toDateString()))->count();
            }
        }

        return $counts;
    }
}
