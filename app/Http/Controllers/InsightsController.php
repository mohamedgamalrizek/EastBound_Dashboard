<?php

namespace App\Http\Controllers;

use App\Models\AccessRole;
use App\Models\CompanyExpense;
use App\Models\PartnerBooking;
use App\Models\Trip;
use App\Models\User;
use App\Models\VendorTransaction;
use App\Models\Website;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InsightsController extends Controller
{
    public function index(Request $request): Response
    {
        $view = $request->string('view', 'company')->toString();
        abort_unless(in_array($view, ['company', 'sales', 'requests', 'profile'], true), 403);
        Gate::authorize('insights.'.$view.'.view');
        $b2bSales = $request->user()->workflowRole() === 'b2bsales';
        $extras = $b2bSales ? collect() : CompanyExpense::whereNotNull('trip_id')->selectRaw('trip_id, sum(amount_cents) as total')->groupBy('trip_id')->pluck('total', 'trip_id');
        $trips = ($b2bSales ? collect() : Trip::with('owner:id,name,team')->get())->map(function (Trip $trip) use ($extras): array {
            $history = collect($trip->history ?? []);
            $contact = $history->first(fn (array $h): bool => str_contains(strtolower($h['message'] ?? ''), 'followup'));
            $quote = $history->first(fn (array $h): bool => str_contains(strtolower($h['message'] ?? ''), 'submit'));
            $approval = $history->first(fn (array $h): bool => str_starts_with(strtolower($h['message'] ?? ''), 'approve'));
            $paid = collect($trip->payments ?? [])->where('status', 'confirmed');

            return [...$trip->only(['id', 'name', 'owner_id', 'stage', 'source', 'website', 'language', 'price_cents', 'arrival', 'departure', 'order_code', 'created_at', 'assigned_at']), 'owner' => $trip->owner, 'contact_at' => $contact['at'] ?? null, 'quote_at' => $quote['at'] ?? null, 'approved_by' => $approval['by'] ?? null, 'won_at' => $paid->min('confirmed_at'), 'received_cents' => $paid->sum('amount_cents'), 'cost_cents' => collect($trip->program ?? [])->where('status', 'booked')->sum('cost_cents') + (int) ($extras[$trip->id] ?? 0), 'program' => $trip->program ?? [], 'payments' => $paid->map(fn (array $p): array => Arr::only($p, ['amount_cents', 'confirmed_at']))->values()->all(), 'services' => count($trip->program ?? []), 'booked' => collect($trip->program ?? [])->where('status', 'booked')->count()];
        });
        $bookings = PartnerBooking::with('user:id,name,payment_terms')->get()->map(fn (PartnerBooking $b): array => [...$b->only(['id', 'user_id', 'status', 'total_cents', 'cost_cents', 'check_in', 'pay_due', 'created_at', 'approved_at', 'paid_at', 'history', 'invoice_code']), 'agency' => $b->user?->name, 'received_cents' => $b->receivedCents(), 'remaining_cents' => max(0, $b->total_cents - $b->receivedCents()), 'sales_approved_at' => $b->sales_approved_at, 'sales_approved_by' => $b->sales_approved_by, 'tailor_made' => (bool) $b->tailor_made, 'payment_terms' => $b->user?->payment_terms, 'payments' => collect($b->payments ?? [])->map(fn (array $p): array => Arr::only($p, ['date', 'amount_cents']))->all(), 'title' => $b->snapshot['title'] ?? '', 'owner_id' => $b->owner_id]);
        $benchmarks = [];
        if ($view === 'profile') {
            $directSalesPeople = $b2bSales ? collect() : User::whereIn('role', AccessRole::keysFor('rep'))->pluck('id');
            foreach (['30', '90', '365', 'all'] as $period) {
                $start = $period === 'all' ? '' : now()->subDays((int) $period)->toDateString();
                $team = $trips->filter(fn (array $t): bool => $t['owner_id'] && $t['created_at'] >= $start);
                $reply = $team->filter(fn (array $t): bool => $t['assigned_at'] && $t['contact_at'])->map(fn (array $t): float => max(0, (strtotime($t['contact_at']) - strtotime($t['assigned_at'])) / 60));
                $values = $directSalesPeople->map(fn (int $id): int => (int) $team->where('owner_id', $id)->whereNotNull('order_code')->sum('price_cents'))->sortDesc()->values();
                $ownValue = $team->where('owner_id', $request->user()->id)->whereNotNull('order_code')->sum('price_cents');
                $approved = $bookings->filter(fn (array $b): bool => $b['created_at'] >= $start && $b['sales_approved_at']);
                $benchmarks[$period] = ['reply' => $reply->avg(), 'slow' => $reply->count() ? round($reply->filter(fn (float $m): bool => $m > 60)->count() / $reply->count() * 100) : 0, 'rank' => $values->filter(fn (int $v): bool => $v > $ownValue)->count() + 1, 'size' => $values->count(), 'approval' => $approved->avg(fn (array $b): float => max(0, (strtotime($b['sales_approved_at']) - strtotime($b['created_at'])) / 86400))];
            }
        }
        if (in_array($request->user()->workflowRole(), ['rep', 'b2bsales'], true)) {
            $trips = $trips->where('owner_id', $request->user()->id)->values();
            $bookings = $bookings->where('owner_id', $request->user()->id)->values();
        }
        if (! $request->user()->can('seeCost')) {
            $trips = $trips->map(fn (array $row): array => Arr::except($row, ['cost_cents', 'program']));
            $bookings = $bookings->map(fn (array $row): array => Arr::except($row, ['cost_cents', 'program']));
        }

        $peopleProfiles = $b2bSales ? AccessRole::B2B_STAFF_PROFILES : ['rep', ...AccessRole::B2B_STAFF_PROFILES];

        return Inertia::render('Insights', [
            'benchmarks' => $benchmarks, 'view' => $view, 'trips' => $trips, 'bookings' => $bookings,
            'people' => User::whereIn('role', AccessRole::keysFor($peopleProfiles))->get(['id', 'name', 'role', 'team']),
            'websites' => $b2bSales ? [] : Website::orderBy('name')->pluck('name')->merge(Trip::whereNotNull('website')->where('website', '!=', 'Manual')->distinct()->pluck('website'))->unique()->values(),
            'expenses' => $view === 'company' && $request->user()->can('seeCost') ? CompanyExpense::whereNull('trip_id')->get(['date', 'amount_cents']) : [],
            'vendorTransactions' => $view === 'company' && $request->user()->can('seeCost') ? VendorTransaction::get(['type', 'amount_cents']) : [],
            'today' => now()->toDateString(),
        ]);
    }

    public function website(Request $request): RedirectResponse
    {
        Gate::authorize('insights.company.create_source');
        $data = $request->validate(['name' => 'required|string|max:255|unique:websites,name']);
        $website = new Website;
        $website->forceFill($data)->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Website added to marketing sources.']);

        return back();
    }
}
