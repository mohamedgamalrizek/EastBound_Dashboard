<?php

namespace App\Http\Controllers;

use App\Models\AccessRole;
use App\Models\PartnerBooking;
use App\Models\SystemSetting;
use App\Models\TravelPackage;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class B2bController extends Controller
{
    public function index(Request $request): Response
    {
        $view = $request->string('view', 'packages')->toString();
        $partner = $request->user()->workflowRole() === 'b2b';
        abort_unless(in_array($view, ['packages', 'bookings', 'partners', 'collections', 'overview', 'reservation'], true), 404);
        if ($partner) {
            abort_unless(in_array($view, ['packages', 'bookings'], true), 403);
        }
        Gate::authorize(($partner ? 'partner.' : 'b2b.').$view.'.view');
        $packages = TravelPackage::query();
        if ($partner) {
            $packages->where('active', true)->select(['id', 'title', 'language', 'destination', 'days', 'nights', 'adult_cents', 'child_cents', 'highlights', 'program', 'included', 'active', 'rates', 'supplements', 'free_under', 'child_max']);
        }
        $canSeeBookingCosts = ! $partner && $request->user()->can('b2b.bookings.view_costs');
        $canSeePackageCosts = ! $partner && $request->user()->can('b2b.packages.view_costs');
        $bookings = PartnerBooking::with(['user:id,name,email,team,payment_terms,credit_limit_cents', 'owner:id,name'])->latest('id');
        if ($partner) {
            $bookings->where('user_id', $request->user()->id);
        }
        if ($view === 'collections') {
            $bookings->where('status', 'Approved');
        }
        $rows = $bookings->get()->map(function (PartnerBooking $booking) use ($canSeeBookingCosts): array {
            $data = $booking->toArray();
            $data['received_cents'] = $booking->receivedCents();
            $data['remaining_cents'] = max(0, $booking->total_cents - $booking->receivedCents());
            $data['travelers'] = collect($booking->travelers ?? [])->map(fn (array $t): array => Arr::except($t, ['copy_path']))->all();
            $data['payments'] = collect($booking->payments ?? [])->map(fn (array $p): array => [
                ...Arr::except($p, ['receipt_path', 'receipts']),
                'receipts' => array_map(fn (array $file): array => Arr::only($file, ['name']), $this->paymentReceipts($p)),
            ])->all();
            if (! $canSeeBookingCosts) {
                unset($data['cost_cents']);
            }

            return $data;
        });

        if (in_array($view, ['overview', 'bookings'], true) && ! $partner) {
            $balances = $rows->whereIn('status', ['Approved', 'Reservation'])->groupBy('user_id')
                ->map(fn ($files): int => $files->sum('remaining_cents'));
            $rows = $rows->map(fn (array $row): array => [
                ...$row,
                'available_credit_cents' => $row['user']['credit_limit_cents'] - ($balances[$row['user_id']] ?? 0),
            ]);
        }

        return Inertia::render(in_array($view, ['overview', 'reservation'], true) ? 'B2bWork' : 'B2b', [
            'salesPeople' => $view === 'overview' ? User::whereIn('role', AccessRole::keysFor('b2bsales'))->where('active', true)->orderBy('name')->get(['id', 'name']) : [],
            'today' => now()->toDateString(),
            'view' => $view, 'partner' => $partner, 'selectedBooking' => $request->integer('booking') ?: null, 'selectedInvoice' => $request->integer('invoice') ?: null, 'credentials' => $view === 'partners' ? $request->session()->pull('partner_credentials') : null, 'packages' => $view === 'packages' ? $packages->orderBy('title')->get()->map(function (TravelPackage $package) use ($partner, $rows, $canSeePackageCosts): array {
                $row = $package->toArray();
                if (! $canSeePackageCosts) {
                    unset($row['adult_cost_cents'], $row['child_cost_cents']);
                    $row['rates'] = collect($package->rates ?? [])->map(fn (array $r): array => Arr::except($r, ['adult_cost_cents', 'child_cost_cents', 'single_cost_cents']))->all();
                    $row['supplements'] = collect($package->supplements ?? [])->map(fn (array $r): array => Arr::except($r, ['cost_cents']))->all();
                }

                return [...$row, 'bookings_count' => $partner ? 0 : $rows->where('travel_package_id', $package->id)->where('status', '!=', 'Rejected')->count()];
            }) : [],
            'bookings' => in_array($view, ['bookings', 'collections', 'overview', 'reservation'], true) || $partner ? $rows : [],
            'partners' => $view === 'partners' ? User::whereIn('role', AccessRole::keysFor('b2b'))->get(['id', 'name', 'email', 'username', 'team', 'active', 'payment_terms', 'credit_limit_cents'])->map(function (User $user) use ($rows): array {
                return [...$user->toArray(), 'bookings_count' => $rows->where('user_id', $user->id)->count(), 'open_balance' => $rows->where('user_id', $user->id)->whereIn('status', ['Approved', 'Reservation'])->sum('remaining_cents')];
            }) : [],
        ]);
    }

    public function packageVisibility(Request $request, TravelPackage $package): RedirectResponse
    {
        Gate::authorize('b2b.packages.update');
        $package->forceFill($request->validate(['active' => 'required|boolean']))->save();

        return back();
    }

    public function package(Request $request): RedirectResponse
    {
        Gate::authorize($request->filled('id') ? 'b2b.packages.update' : 'b2b.packages.create');
        $data = $request->validate([
            'id' => 'nullable|integer|exists:travel_packages,id', 'title' => 'required|string|max:255',
            'language' => ['required', Rule::in(['English', 'Spanish', 'Italian', 'French'])], 'destination' => 'required|string|max:255',
            'days' => 'required|integer|min:1|max:365', 'nights' => 'required|integer|min:0|max:365|lt:days',
            'adult_cents' => 'required|integer|min:1|max:100000000', 'child_cents' => 'required|integer|min:0|max:100000000',
            'adult_cost_cents' => 'required|integer|min:0|max:100000000', 'child_cost_cents' => 'required|integer|min:0|max:100000000',
            'rates' => 'nullable|array|max:50', 'rates.*' => 'array:season,from,to,adult_cents,child_cents,single_cents,adult_cost_cents,child_cost_cents,single_cost_cents',
            'rates.*.season' => ['required', Rule::in(['Low', 'Shoulder', 'High', 'Peak'])], 'rates.*.from' => 'required|date_format:Y-m-d', 'rates.*.to' => 'required|date_format:Y-m-d|after_or_equal:rates.*.from',
            'rates.*.adult_cents' => 'required|integer|min:1|max:100000000', 'rates.*.child_cents' => 'required|integer|min:0|max:100000000', 'rates.*.single_cents' => 'required|integer|min:0|max:100000000',
            'rates.*.adult_cost_cents' => 'required|integer|min:0|max:100000000', 'rates.*.child_cost_cents' => 'required|integer|min:0|max:100000000', 'rates.*.single_cost_cents' => 'required|integer|min:0|max:100000000',
            'free_under' => 'sometimes|required|integer|min:0|max:17', 'child_max' => 'sometimes|required|integer|min:1|max:17|gte:free_under',
            'supplements' => 'nullable|array|max:50', 'supplements.*' => 'array:name,price_cents,cost_cents,mandatory', 'supplements.*.name' => 'required|string|max:255', 'supplements.*.price_cents' => 'required|integer|min:0|max:100000000', 'supplements.*.cost_cents' => 'required|integer|min:0|max:100000000', 'supplements.*.mandatory' => 'required|boolean',
            'highlights' => 'nullable|string|max:5000', 'program' => 'required|string|max:20000', 'included' => 'nullable|string|max:10000', 'active' => 'required|boolean',
        ]);
        $rates = collect($data['rates'] ?? [])->sortBy('from')->values();
        foreach ($rates as $index => $rate) {
            if ($index > 0 && $rate['from'] <= $rates[$index - 1]['to']) {
                throw ValidationException::withMessages(['rates' => 'Season periods must not overlap.']);
            }
        }
        $package = isset($data['id']) ? TravelPackage::findOrFail($data['id']) : new TravelPackage;
        unset($data['id']);
        $package->forceFill($data)->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Package saved. Partner visibility has been updated.']);

        return back();
    }

    public function book(Request $request, TravelPackage $package): RedirectResponse
    {
        Gate::authorize('partner.packages.book');
        abort_unless($request->user()->workflowRole() === 'b2b', 403);
        $data = $request->validate(['singles' => 'sometimes|required|integer|min:0|lte:adults', 'child_ages' => 'sometimes|array|max:1000', 'child_ages.*' => 'required|integer|min:0|max:17', 'supplement_ids' => 'sometimes|array|max:50', 'supplement_ids.*' => 'required|integer|min:0', 'check_in' => 'required|date_format:Y-m-d|after_or_equal:'.now()->addDays(SystemSetting::current()->resolved()['booking_notice_days'])->toDateString(), 'adults' => 'required|integer|min:1|max:1000', 'children' => 'required|integer|min:0|max:1000', 'nationality' => 'required|string|max:100', 'notes' => 'nullable|string|max:5000']);
        DB::transaction(function () use ($request, $package, $data): void {
            $package = TravelPackage::lockForUpdate()->findOrFail($package->id);
            abort_unless($package->active, 404);
            $rate = $package->rates ? collect($package->rates)->first(fn (array $r): bool => $r['from'] <= $data['check_in'] && $r['to'] >= $data['check_in']) : ['adult_cents' => $package->adult_cents, 'child_cents' => $package->child_cents, 'adult_cost_cents' => $package->adult_cost_cents, 'child_cost_cents' => $package->child_cost_cents, 'single_cents' => 0, 'single_cost_cents' => 0];
            if (! $rate) {
                throw ValidationException::withMessages(['check_in' => 'No season rate is available for this date.']);
            }
            $children = (int) $data['children'];
            if ($package->rates) {
                if (count($data['child_ages'] ?? []) !== $children || collect($data['child_ages'] ?? [])->contains(fn (int $age): bool => $age > $package->child_max)) {
                    throw ValidationException::withMessages(['child_ages' => 'Enter a valid age for every child.']);
                }
                $children = collect($data['child_ages'] ?? [])->filter(fn (int $age): bool => $age >= $package->free_under)->count();
            }
            $supplementIds = array_map('intval', $data['supplement_ids'] ?? []);
            foreach ($supplementIds as $id) {
                if (! array_key_exists($id, $package->supplements ?? [])) {
                    throw ValidationException::withMessages(['supplement_ids' => 'Choose a supplement from this package.']);
                }
            }
            $lines = [['label' => 'Adults × '.$data['adults'].(! empty($rate['season']) ? ' — '.$rate['season'].' season' : ''), 'amount_cents' => $data['adults'] * $rate['adult_cents']]];
            if ($children > 0) {
                $lines[] = ['label' => 'Children × '.$children, 'amount_cents' => $children * $rate['child_cents']];
            }
            if ($children < $data['children']) {
                $lines[] = ['label' => 'Infants × '.($data['children'] - $children).' — free', 'amount_cents' => 0];
            }
            if (! empty($data['singles'])) {
                $lines[] = ['label' => 'Single supplement × '.$data['singles'], 'amount_cents' => $data['singles'] * $rate['single_cents']];
            }
            $total = $data['adults'] * $rate['adult_cents'] + $children * $rate['child_cents'] + ($data['singles'] ?? 0) * $rate['single_cents'];
            $cost = $data['adults'] * $rate['adult_cost_cents'] + $children * $rate['child_cost_cents'] + ($data['singles'] ?? 0) * $rate['single_cost_cents'];
            $supplements = [];
            foreach ($package->supplements ?? [] as $index => $supplement) {
                if ($supplement['mandatory'] || in_array($index, $supplementIds, true)) {
                    $supplements[] = $supplement['name'];
                    $lines[] = ['label' => $supplement['name'].' × '.($data['adults'] + $children), 'amount_cents' => ($data['adults'] + $children) * $supplement['price_cents']];
                    $total += ($data['adults'] + $children) * $supplement['price_cents'];
                    $cost += ($data['adults'] + $children) * $supplement['cost_cents'];
                }
            }
            $childAges = $package->rates ? array_map('intval', $data['child_ages'] ?? []) : null;
            unset($data['child_ages'], $data['supplement_ids']);
            $data['travelers'] = $this->travelers($request, $data['adults'], $data['children'], (bool) $package->rates, $childAges);
            $booking = new PartnerBooking;
            $booking->forceFill([...$data, 'user_id' => $request->user()->id, 'travel_package_id' => $package->id, 'snapshot' => [...$package->only(['title', 'language', 'destination', 'days', 'nights', 'program', 'included']), 'adult_cents' => $rate['adult_cents'], 'child_cents' => $rate['child_cents'], 'season' => $rate['season'] ?? null, 'supplements' => $supplements],
                'price_lines' => $lines, 'owner_id' => $this->nextOwner(), 'total_cents' => $total,
                'cost_cents' => $cost,
                'history' => [['action' => 'Requested', 'by' => $request->user()->name, 'at' => now()->toIso8601String()]]])->save();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Booking request sent. Our team will confirm availability.']);

        return redirect()->to(route('b2b.index', ['view' => 'packages']).'#my-bookings');
    }

    /** @return list<array<string, mixed>> */
    private function travelers(Request $request, int $adults, int $children, bool $required, ?array $childAges = null): array
    {
        $data = $request->validate([
            'travelers' => [$required ? 'required' : 'sometimes', 'array', 'size:'.($adults + $children)],
            'travelers.*' => 'array:type,age,name,nationality,passport,id_number,copy',
            'travelers.*.type' => ['required', Rule::in(['Adult', 'Child'])],
            'travelers.*.age' => 'nullable|integer|min:0|max:17',
            'travelers.*.name' => 'required|string|max:255', 'travelers.*.nationality' => 'required|string|max:100',
            'travelers.*.passport' => 'required|string|max:100', 'travelers.*.id_number' => 'nullable|string|max:100',
            'travelers.*.copy' => 'nullable|file|mimes:pdf,png,jpg,jpeg|max:10240',
        ]);
        $travelers = $data['travelers'] ?? [];
        if ($travelers && (collect($travelers)->where('type', 'Adult')->count() !== $adults || collect($travelers)->where('type', 'Child')->count() !== $children)) {
            throw ValidationException::withMessages(['travelers' => 'The traveler list must match the adults and children.']);
        }
        if ($childAges !== null) {
            $travelerAges = collect($travelers)->where('type', 'Child')
                ->map(fn (array $traveler): ?int => isset($traveler['age']) ? (int) $traveler['age'] : null)->values()->all();
            if ($travelerAges !== $childAges) {
                throw ValidationException::withMessages(['child_ages' => 'Child ages must match the traveler details.']);
            }
        }
        foreach ($travelers as $index => &$traveler) {
            unset($traveler['copy']);
            if ($request->hasFile("travelers.$index.copy")) {
                $file = $request->file("travelers.$index.copy");
                $traveler['copy_path'] = $file->store('b2b-passports', 'local');
                $traveler['copy_name'] = $file->getClientOriginalName();
            }
        }

        return $travelers;
    }

    public function travelerCopy(Request $request, PartnerBooking $booking, int $index): BinaryFileResponse
    {
        $partner = $request->user()->workflowRole() === 'b2b';
        Gate::authorize($partner ? 'partner.bookings.download_traveler' : 'b2b.bookings.download_traveler');
        abort_if($partner && $booking->user_id !== $request->user()->id, 403);
        $traveler = $booking->travelers[$index] ?? null;
        abort_unless($traveler && ! empty($traveler['copy_path']), 404);

        return response()->download(Storage::disk('local')->path($traveler['copy_path']), $traveler['copy_name']);
    }

    private function nextOwner(): ?int
    {
        $loads = PartnerBooking::whereIn('status', ['Pending', 'Reservation'])->selectRaw('owner_id, count(*) as total')->groupBy('owner_id')->pluck('total', 'owner_id');

        return User::whereIn('role', AccessRole::keysFor('b2bsales'))->where('active', true)->orderBy('id')->get()->sortBy(fn (User $user): int => (int) ($loads[$user->id] ?? 0))->first()?->id;
    }

    public function tailorMade(Request $request): RedirectResponse
    {
        Gate::authorize('partner.packages.create_request');
        abort_unless($request->user()->workflowRole() === 'b2b', 403);
        $data = $request->validate([
            'check_in' => 'required|date_format:Y-m-d|after_or_equal:'.now()->addDays(SystemSetting::current()->resolved()['booking_notice_days'])->toDateString(),
            'adults' => 'required|integer|min:1|max:40', 'children' => 'required|integer|min:0|max:20',
            'singles' => 'required|integer|min:0|lte:adults', 'nationality' => 'required|string|max:100', 'notes' => 'nullable|string|max:5000',
            'tailor_made' => 'required|array:title,destination,days,nights,hotel,budget_cents,services,program',
            'tailor_made.title' => 'nullable|string|max:255', 'tailor_made.destination' => 'required|string|max:255',
            'tailor_made.days' => 'required|integer|min:1|max:60', 'tailor_made.nights' => 'required|integer|min:0|lt:tailor_made.days',
            'tailor_made.hotel' => ['required', Rule::in(['3 stars', '4 stars', '5 stars', '5 stars deluxe', 'Mixed — as suggested'])],
            'tailor_made.budget_cents' => 'nullable|integer|min:0|max:100000000', 'tailor_made.services' => 'present|array|max:9',
            'tailor_made.services.*' => ['string', Rule::in(['Hotels', 'Airport transfers', 'Private transport', 'Tour guide', 'Domestic flights', 'Nile cruise', 'Entrance fees', 'Meals', 'Visa assistance'])],
            'tailor_made.program' => 'required|string|max:20000',
        ]);
        $data['travelers'] = $this->travelers($request, $data['adults'], $data['children'], true);
        $trip = $data['tailor_made'];
        $booking = new PartnerBooking;
        $booking->forceFill([...$data, 'user_id' => $request->user()->id, 'owner_id' => $this->nextOwner(),
            'snapshot' => ['title' => $trip['title'] ?: 'Tailor-made — '.$trip['destination'], 'destination' => $trip['destination'], 'days' => $trip['days'], 'nights' => $trip['nights'], 'program' => $trip['program'], 'included' => implode(', ', $trip['services'])],
            'total_cents' => 0, 'cost_cents' => 0, 'history' => [['action' => 'Tailor-made request sent', 'by' => $request->user()->name, 'at' => now()->toIso8601String()]],
        ])->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tailor-made request sent — our team will price it and confirm.']);

        return redirect()->to(route('b2b.index', ['view' => 'packages']).'#my-bookings');
    }

    public function decision(Request $request, PartnerBooking $booking): RedirectResponse
    {
        $action = $request->validate(['action' => ['required', Rule::in(['approve', 'reject', 'confirm', 'unavailable', 'assign'])]])['action'];
        Gate::authorize(match ($action) {
            'assign' => 'b2b.overview.assign',
            'confirm' => 'b2b.reservation.confirm',
            'unavailable' => 'b2b.reservation.reject',
            default => 'b2b.bookings.'.$action,
        });
        DB::transaction(function () use ($request, $booking, $action): void {
            $booking = PartnerBooking::lockForUpdate()->findOrFail($booking->id);
            if ($action === 'assign') {
                abort_unless(in_array($booking->status, ['Pending', 'Reservation'], true), 403);
                $owner = $request->validate(['owner_id' => ['required', Rule::exists('users', 'id')->whereIn('role', AccessRole::keysFor('b2bsales'))->where('active', true)]]);
                $booking->owner_id = $owner['owner_id'];
            } elseif (in_array($action, ['confirm', 'unavailable'], true)) {
                abort_unless($booking->status === 'Reservation', 409);
                $notes = $request->validate(['reservation_note' => [$action === 'confirm' ? 'required' : 'nullable', 'string', 'max:10000']]);
                $booking->reservation_note = $notes['reservation_note'] ?? null;
                $booking->reservation_by = $request->user()->name;
                $booking->reservation_at = now();
                $booking->status = $action === 'confirm' ? 'Approved' : 'Rejected';
                if ($action === 'confirm') {
                    $booking->approved_at = now();
                    $booking->invoice_code = 'INV-B2B-'.now()->format('Y').'-'.$booking->id;
                } else {
                    $booking->reason = 'Not available on these dates'.($booking->reservation_note ? ' — '.$booking->reservation_note : '. Please contact us for other dates.');
                }
            } else {
                abort_unless($booking->status === 'Pending', 409);
                if ($action === 'approve') {
                    $data = $request->validate(['pay_due' => 'required|date_format:Y-m-d|after_or_equal:today']);
                    if ($booking->tailor_made) {
                        $pricing = $request->validate(['total_cents' => 'required|integer|min:1|max:100000000000', 'cost_cents' => 'required|integer|min:0|max:100000000000']);
                        $booking->total_cents = $pricing['total_cents'];
                        $booking->cost_cents = $pricing['cost_cents'];
                        $booking->price_lines = [['label' => 'Tailor-made: '.$booking->snapshot['title'], 'amount_cents' => $pricing['total_cents']]];
                    }
                    $partner = $booking->user()->lockForUpdate()->firstOrFail();
                    if ($partner->payment_terms === 'Credit') {
                        $outstanding = PartnerBooking::where('user_id', $partner->id)->whereIn('status', ['Approved', 'Reservation'])->get()->sum(fn (PartnerBooking $b): int => max(0, $b->total_cents - $b->receivedCents()));
                        if ($booking->total_cents > $partner->credit_limit_cents - $outstanding) {
                            throw ValidationException::withMessages(['credit' => 'The booking exceeds the partner’s available credit. Raise the limit or collect an outstanding payment first.']);
                        }
                    }
                    $booking->status = 'Reservation';
                    $booking->sales_approved_by = $request->user()->name;
                    $booking->sales_approved_at = now();
                    $booking->owner_id ??= $request->user()->id;
                    $booking->pay_due = $data['pay_due'];
                } else {
                    $booking->reason = $request->validate(['reason' => 'required|string|max:2000'])['reason'];
                    $booking->status = 'Rejected';
                }
            }
            $booking->history = [...($booking->history ?? []), ['action' => $action, 'by' => $request->user()->name, 'role' => $request->user()->workflowRole(), 'at' => now()->toIso8601String()]];
            $booking->save();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Booking updated successfully.']);

        return back();
    }

    public function partner(Request $request): RedirectResponse
    {
        Gate::authorize($request->filled('id') ? 'b2b.partners.update' : 'b2b.partners.create');
        $existing = $request->filled('id') ? User::findOrFail($request->integer('id')) : null;
        abort_if($existing && $existing->workflowRole() !== 'b2b', 403);
        if ($existing && $request->boolean('reset_password')) {
            $password = Str::password(16);
            $existing->forceFill(['password' => $password, 'remember_token' => null])->save();
            $request->session()->flash('partner_credentials', ['username' => $existing->username ?: $existing->email, 'password' => $password]);
            Inertia::flash('toast', ['type' => 'success', 'message' => 'New partner password generated.']);

            return back();
        }
        $data = $request->validate(['id' => 'nullable|integer|exists:users,id', 'name' => 'required|string|max:255', 'email' => ['required', 'email', 'lowercase', 'max:255', Rule::unique('users')->ignore($existing)], 'payment_terms' => ['sometimes', Rule::in(['Cash', 'Credit'])], 'credit_limit_cents' => 'sometimes|required|integer|min:0|max:100000000000', 'team' => 'nullable|string|max:255', 'active' => 'required|boolean', 'username' => ['nullable', 'string', 'lowercase', 'regex:/^[a-z0-9_-]+$/', 'max:50', Rule::unique('users')->ignore($existing), Rule::unique('users', 'email')->ignore($existing)], 'password' => ['nullable', 'string', 'min:12', 'max:255']]);
        if (($data['payment_terms'] ?? $existing?->payment_terms) === 'Credit' && ($data['credit_limit_cents'] ?? $existing?->credit_limit_cents ?? 0) <= 0) {
            throw ValidationException::withMessages(['credit_limit_cents' => 'Enter a positive credit limit for a credit partner.']);
        }
        $user = isset($data['id']) ? User::findOrFail($data['id']) : new User;
        abort_if($user->exists && $user->workflowRole() !== 'b2b', 403);
        unset($data['id']);
        $generated = null;
        if (empty($data['password'])) {
            if ($user->exists) {
                unset($data['password']);
            } else {
                $generated = Str::password(16);
                $data['password'] = $generated;
            }
        }
        if ($user->exists && isset($data['password'])) {
            $data['remember_token'] = null;
        }
        $user->forceFill([...$data, 'role' => 'b2b', 'email_verified_at' => now()])->save();

        if ($generated) {
            $request->session()->flash('partner_credentials', ['username' => $user->username ?: $user->email, 'password' => $generated]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Partner account saved successfully.']);

        return back();
    }

    public function destroyPartner(User $user): RedirectResponse
    {
        Gate::authorize('b2b.partners.delete');
        abort_unless($user->workflowRole() === 'b2b', 403);
        if (PartnerBooking::where('user_id', $user->id)->exists()) {
            throw ValidationException::withMessages(['partner' => 'This agency has booking history. Deactivate its access instead of deleting it.']);
        }
        $user->forceDelete();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Partner account deleted.']);

        return back();
    }

    public function payment(Request $request, PartnerBooking $booking): RedirectResponse
    {
        Gate::authorize('b2b.collections.collect');
        $data = $request->validate([
            'amount_cents' => 'required|integer|min:1|max:100000000000',
            'date' => 'required|date_format:Y-m-d|before_or_equal:today',
            'method' => ['required', Rule::in(['Bank transfer', 'Cash', 'Card', 'Cheque', 'Other'])],
            'reference' => 'nullable|string|max:255',
            'receipt' => 'required_without:receipts|nullable|file|mimes:pdf,png,jpg,jpeg|max:10240',
            'receipts' => 'required_without:receipt|array|list|min:1|max:10',
            'receipts.*' => 'required|file|mimes:pdf,png,jpg,jpeg|max:10240',
        ]);
        $files = $request->file('receipts', []);
        if ($request->hasFile('receipt')) {
            $files[] = $request->file('receipt');
        }
        unset($data['receipt'], $data['receipts']);
        $receipts = [];
        try {
            foreach ($files as $file) {
                $path = $file->store('b2b-receipts', 'local');
                abort_unless($path, 500);
                $receipts[] = ['path' => $path, 'name' => $file->getClientOriginalName()];
            }
            DB::transaction(function () use ($request, $booking, $data, $receipts): void {
                $booking = PartnerBooking::lockForUpdate()->findOrFail($booking->id);
                abort_unless($booking->status === 'Approved' && ! $booking->paid_at, 409);
                if ($data['amount_cents'] > $booking->total_cents - $booking->receivedCents()) {
                    throw ValidationException::withMessages(['amount_cents' => 'Payment exceeds the remaining balance.']);
                }
                $booking->payments = [...($booking->payments ?? []), [...$data, 'id' => (string) Str::uuid(), 'receipts' => $receipts, 'by' => $request->user()->name]];
                if ($booking->receivedCents() === (int) $booking->total_cents) {
                    $booking->paid_at = collect($booking->payments)->max('date');
                }
                $booking->history = [...($booking->history ?? []), ['action' => 'payment', 'by' => $request->user()->name, 'role' => $request->user()->workflowRole(), 'at' => now()->toIso8601String()]];
                $booking->save();
            });
        } catch (\Throwable $error) {
            Storage::disk('local')->delete(array_column($receipts, 'path'));
            throw $error;
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Payment recorded and balance updated.']);

        return back();
    }

    public function receipt(Request $request, PartnerBooking $booking, string $payment): StreamedResponse
    {
        $partner = $request->user()->workflowRole() === 'b2b';
        Gate::authorize($partner ? 'partner.bookings.download_receipt' : 'b2b.collections.download_receipt');
        abort_if($partner && $booking->user_id !== $request->user()->id, 403);
        $row = collect($booking->payments ?? [])->firstWhere('id', $payment);
        $file = $row ? ($this->paymentReceipts($row)[$request->integer('attachment')] ?? null) : null;
        abort_unless($file && Storage::disk('local')->exists($file['path']), 404);

        return Storage::disk('local')->download($file['path'], $file['name']);
    }

    /** @return list<array{path: string, name: string}> */
    private function paymentReceipts(array $payment): array
    {
        return $payment['receipts'] ?? (isset($payment['receipt_path'])
            ? [['path' => $payment['receipt_path'], 'name' => $payment['receipt_name']]]
            : []);
    }
}
