<?php

namespace App\Http\Controllers;

use App\Actions\CustomerProfiles;
use App\Models\AccessRole;
use App\Models\CompanyExpense;
use App\Models\Hotel;
use App\Models\SystemSetting;
use App\Models\Trip;
use App\Models\TripProgramTemplate;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TripController extends Controller
{
    private function access(Request $request, ?Trip $trip = null): void
    {
        abort_if($request->user()->workflowRole() === 'b2b', 403);
        if ($trip && $request->user()->workflowRole() === 'rep') {
            abort_unless($trip->owner_id === $request->user()->id, 404);
        }
        if ($trip && $request->user()->workflowRole() === 'reservation') {
            abort_unless($trip->order_code || ($request->user()->can('seeCost') && ! empty($trip->travelers)), 404);
        }
    }

    public function index(Request $request, CustomerProfiles $customers): Response
    {
        $this->access($request);
        $view = $request->string('view', 'leads')->toString();
        abort_unless(in_array($view, ['reservations', 'confirmed', 'leads', 'lost', 'assign', 'quotations', 'approvals', 'customers', 'orders', 'payments'], true), 403);
        Gate::authorize('trips.'.$view.'.view');
        if ($view === 'customers') {
            return Inertia::render('Customers', [
                'customers' => $customers->summaries($request->user()),
                'view' => $view,
            ]);
        }
        $query = Trip::with('owner:id,name,team')->select(['id', 'owner_id', 'name', 'email', 'phone', 'language', 'country', 'website', 'source', 'adults', 'children', 'departure', 'destination', 'interest', 'arrival', 'stage', 'price_cents', 'order_code', 'customer_code']);
        if ($request->user()->workflowRole() === 'rep') {
            $query->where('owner_id', $request->user()->id);
        }
        $orderStages = ['sales_order', 'booked', 'completed'];
        if ($view === 'reservations') {
            $query->whereIn('stage', $orderStages)
                ->whereNotNull('order_code')
                ->orderByRaw('case when stage = ? then 0 else 1 end', ['sales_order'])
                ->orderByRaw('case when stage = ? then arrival end', ['sales_order']);
        }
        if ($view === 'confirmed') {
            $query->where('stage', 'completed');
        }
        if ($view === 'assign') {
            $query->whereNull('owner_id');
        }
        if ($view === 'lost') {
            $query->where('stage', 'lost');
        }
        if ($view === 'leads' && $request->user()->workflowRole() !== 'rep') {
            $query->where('stage', '!=', 'lost');
        }
        if ($view === 'approvals') {
            $query->where('stage', 'pending_approval');
        }
        if ($view === 'orders') {
            $query->whereNotNull('order_code');
        }
        if ($view === 'quotations') {
            $query->where(function (Builder $quotations) use ($orderStages): void {
                $quotations->whereIn('stage', ['quotation', 'changes', 'pending_approval', 'approved', 'accepted'])
                    ->orWhere(fn (Builder $orders): Builder => $orders->whereIn('stage', $orderStages)->whereNotNull('order_code'));
            });
        }
        if ($view === 'payments') {
            $query->whereIn('stage', ['accepted', ...$orderStages])
                ->whereJsonLength('payments', '>', 0)
                ->orderByRaw('case when stage = ? then 1 else 0 end', ['completed']);
        }

        if (in_array($view, ['leads', 'lost'], true)) {
            $canDelete = $request->user()->can('trips.leads.delete');
            if ($canDelete) {
                $query->addSelect(['invoice_code', 'program', 'payments']);
            }
            $leads = $query->latest('id')->paginate(30)->withQueryString()->through(fn (Trip $trip): array => [
                ...Arr::except($trip->toArray(), ['invoice_code', 'program', 'payments']),
                'can_delete_lead' => $canDelete && $trip->canMoveToLeadTrash(),
            ]);

            return Inertia::render('Sales', ['trips' => $leads, 'view' => $view]);
        }
        $query->addSelect(['program', 'payments', 'history', 'created_at', 'assigned_at']);
        $rows = $query->latest('id')->paginate(30)->withQueryString()->through(function (Trip $trip) use ($request, $view): array {
            $row = $trip->toArray();
            $program = collect($trip->program ?? []);
            $payments = collect($trip->payments ?? []);
            $row['services'] = $program->count();
            $row['booked'] = $program->where('status', 'booked')->count();
            $row['all_paid'] = $trip->stage === 'booked' && $this->allPaid($trip);
            $row['can_delete_lead'] = $view === 'assign' && $request->user()->can('trips.leads.delete') && $trip->canMoveToLeadTrash();
            $row['received_cents'] = $payments->where('status', 'confirmed')->sum('amount_cents');
            $row['last_activity'] = collect($trip->history ?? [])->last()['at'] ?? null;
            if ($request->user()->can('seeCost')) {
                $row['cost_cents'] = $program->where('status', 'booked')->sum('cost_cents');
            }
            $row['payments'] = $request->user()->canAny(['trips.payments.view', 'trips.payments.view_plan']) ? $payments->map(fn (array $payment): array => Arr::except([...$payment, 'has_proof' => ! empty($payment['proof'])], ['proof', 'proof_name']))->all() : [];
            if ($view === 'payments') {
                $row['payment_revision'] = $this->paymentRevision($trip);
            }
            unset($row['program'], $row['history']);

            return $row;
        });

        return Inertia::render('SalesQueue', [
            'trips' => $rows, 'view' => $view,
            'reps' => $view === 'assign' ? User::whereIn('role', AccessRole::keysFor('rep'))->where('active', true)->get(['id', 'name', 'team']) : [],
            'recent' => $view === 'assign' ? Trip::with('owner:id,name,team')->whereNotNull('assigned_at')->latest('assigned_at')->limit(5)->get(['id', 'name', 'owner_id', 'stage']) : [],
        ]);
    }

    public function customerProfile(Request $request, Trip $trip, CustomerProfiles $customers): Response
    {
        Gate::authorize('trips.customers.view');
        Gate::authorize('trips.file.view');
        $this->access($request, $trip);
        abort_unless($trip->stage === 'completed', 404);

        return Inertia::render('CustomerProfile', [
            ...$customers->profile($request->user(), $trip),
            'view' => 'customers',
        ]);
    }

    public function followups(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->canViewLeadFollowUps(), 403);

        $leads = Trip::openForFollowUps($user)->with('owner:id,name,team')->orderBy('id')
            ->get(['id', 'name', 'phone', 'interest', 'owner_id', 'stage', 'history'])
            ->map(fn (Trip $trip): array => [
                'id' => $trip->id,
                'name' => $trip->name,
                'phone' => $trip->phone,
                'interest' => $trip->interest,
                'owner' => $trip->owner,
                'stage' => $trip->stage,
                'latest_followup' => $trip->latestFollowUp(),
            ]);

        return Inertia::render('FollowUps', [
            'leads' => $leads,
            'today' => now()->toDateString(),
            'showOwner' => $user->workflowRole() !== 'rep',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('trips.leads.create');
        $data = $request->validate([
            'name' => 'required|string|max:255', 'email' => 'required|email|max:255', 'phone' => 'required|string|max:50',
            'country' => 'nullable|string|max:100', 'website' => 'nullable|string|max:255', 'language' => 'required|string|max:50', 'source' => 'nullable|string|max:255', 'destination' => 'required|string|max:255',
            'arrival' => 'required|date_format:Y-m-d', 'departure' => 'required|date_format:Y-m-d|after:arrival',
            'adults' => 'required|integer|min:1|max:1000', 'children' => 'required|integer|min:0|max:1000',
            'price_cents' => 'sometimes|required|integer|min:0|max:100000000000',
            'budget_cents' => 'sometimes|required|integer|min:0|max:100000000000',
            'hotel_level' => ['sometimes', 'required', Rule::in(['5 Stars Luxury', '4 Stars Superior', 'Boutique / Nile Cruise'])],
            'interest' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:10000',
        ]);
        $trip = new Trip;
        $trip->forceFill($data);
        if ($request->user()->workflowRole() === 'rep') {
            $trip->owner_id = $request->user()->id;
            $trip->assigned_at = now();
        }
        $trip->record($request->user(), 'Lead created.');
        $trip->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lead created successfully.']);

        return to_route('trips.show', $trip);
    }

    private function allServicesBooked(Trip $trip): bool
    {
        return ! empty($trip->program) && collect($trip->program)->every(fn (array $line): bool => ($line['status'] ?? '') === 'booked');
    }

    private function clientPaidInFull(Trip $trip): bool
    {
        return ! empty($trip->payments)
            && collect($trip->payments)->every(fn (array $payment): bool => $payment['status'] === 'confirmed')
            && collect($trip->payments)->sum('amount_cents') >= $trip->price_cents;
    }

    private function vendorBillsPaid(Trip $trip): bool
    {
        return $this->allServicesBooked($trip) && collect($trip->program)->every(
            fn (array $line): bool => ! empty($line['installments']) && collect($line['installments'])->every(fn (array $payment): bool => $payment['paid']),
        );
    }

    private function allPaid(Trip $trip): bool
    {
        return $this->clientPaidInFull($trip) && $this->vendorBillsPaid($trip);
    }

    private function paymentRevision(Trip $trip): string
    {
        return hash('sha256', (string) $trip->getRawOriginal('payments'));
    }

    public function show(Request $request, Trip $trip): Response
    {
        Gate::authorize('trips.file.view');
        $this->access($request, $trip);
        $data = $trip->load('owner:id,name,team')->toArray();
        $data['can_delete_lead'] = $request->user()->can('trips.leads.delete') && $trip->canMoveToLeadTrash();
        $data['client_paid_in_full'] = $this->clientPaidInFull($trip);
        $data['confirmation_ready'] = $this->allServicesBooked($trip) && $data['client_paid_in_full'];
        $data['all_paid'] = $this->allPaid($trip);
        $data['trip_ended'] = $trip->departure !== null && $trip->departure < now()->toDateString();
        $data['sla_seconds'] = $trip->assigned_at ? max(0, (SystemSetting::current()->resolved()['sla_minutes'] * 60) - (int) Carbon::parse($trip->assigned_at)->diffInSeconds(now())) : null;
        $data['travelers'] = array_map(function (array $traveler): array {
            $traveler['has_passport'] = ! empty($traveler['passport_path']);
            unset($traveler['passport_path']);

            return $traveler;
        }, $trip->travelers ?? []);
        $data['payments'] = array_map(function (array $payment): array {
            $payment['has_proof'] = ! empty($payment['proof']);
            unset($payment['proof']);

            return $payment;
        }, $trip->payments ?? []);
        $data['payment_revision'] = $this->paymentRevision($trip);
        $data['payment_today'] = now()->toDateString();
        $data['followup_open'] = $trip->canTrackFollowUps();
        if (! $request->user()->can('seePlan')) {
            $data['payments'] = [];
        }

        $canPriceProgram = in_array($trip->stage, ['new', 'quotation', 'changes'], true) && $request->user()->can('trips.quotations.update');
        if (! $request->user()->can('seeCost')) {
            $data['program'] = array_map(fn (array $line): array => Arr::except($line, ['cost_cents', 'installments', 'vendor', 'due', 'bill_code', ...($canPriceProgram ? [] : ['manual_estimate_cents'])]), $data['program'] ?? []);
        }

        $canBook = $trip->stage === 'sales_order' && $request->user()->can('trips.reservations.book');
        $canSeeAccounting = $trip->order_code && $request->user()->can('seeAcc');
        $canAddTripExpense = $canSeeAccounting && $trip->stage !== 'completed' && $request->user()->can('accounting.expenses.create');
        $vendorNames = $canBook || $canAddTripExpense ? Vendor::orderBy('name')->pluck('name') : [];
        $hotelFields = ['name', 'city', 'room_categories'];
        $activities = Vendor::where('type', 'Activity')->orderBy('name')->get(['name', 'country']);
        if ($canPriceProgram) {
            $hotelFields = [...$hotelFields, 'room_types', 'rate_periods', 'supplements'];
            $rates = DB::table('activity_rates')->orderBy('city')->orderBy('name')->get(['city', 'name', 'cost_cents']);
            $activities = $rates->concat($activities->reject(fn (Vendor $vendor): bool => $rates->contains('name', $vendor->name)));
        }

        return Inertia::render('Trip', [
            'trip' => $data,
            'hotels' => Hotel::orderBy('name')->get($hotelFields),
            'activities' => $activities,
            'templates' => TripProgramTemplate::orderBy('name')->get(['id', 'name', 'program']),
            'reps' => $request->user()->canAny(['trips.assign.assign', 'trips.lost.reopen']) ? User::whereIn('role', AccessRole::keysFor('rep'))->where('active', true)->get(['id', 'name', 'team']) : [],
            'reservationVendors' => $canBook ? $vendorNames : [],
            'reservationPartners' => $canBook ? User::whereIn('role', AccessRole::keysFor('b2b'))->where('active', true)->orderBy('name')->pluck('name')->unique()->values() : [],
            'tripExpenses' => $canSeeAccounting ? CompanyExpense::where('trip_id', $trip->id)->orderBy('id')->get(['id', 'date', 'description', 'vendor', 'amount_cents', 'receipt_name']) : [],
            'accountingVendors' => $canAddTripExpense ? $vendorNames : [],
        ]);
    }

    public function update(Request $request, Trip $trip): RedirectResponse
    {
        $this->access($request, $trip);
        DB::transaction(function () use ($request, $trip): void {
            $trip = Trip::lockForUpdate()->findOrFail($trip->id);
            $this->access($request, $trip);
            $action = $request->string('action')->toString();
            $abilities = [
                'travelers' => 'trips.file.edit_travelers', 'passport' => 'trips.file.upload_passport',
                'verify' => 'trips.file.verify_traveler', 'requirements' => 'trips.file.update',
                'book' => 'trips.reservations.book', 'installments' => 'accounting.bills.update',
                'pay' => 'accounting.bills.pay', 'close' => 'trips.orders.close', 'assign' => 'trips.assign.assign',
                'save' => 'trips.quotations.update', 'save_template' => 'trips.quotations.create_template',
                'submit' => 'trips.quotations.submit', 'approve' => 'trips.approvals.approve', 'return' => 'trips.approvals.return',
                'accept' => 'trips.quotations.accept', 'plan' => 'trips.payments.update', 'upload' => 'trips.payments.upload',
                'confirm' => 'trips.payments.confirm', 'reject' => 'trips.payments.reject', 'followup' => 'trips.file.create_followup',
                'lose' => 'trips.lost.mark_lost', 'reopen' => 'trips.lost.reopen',
            ];
            abort_unless(isset($abilities[$action]), 422);
            Gate::authorize($abilities[$action]);
            $editableRequirementsStages = ['new', 'quotation', 'changes'];
            $allowed = ['travelers' => ['new', 'quotation', 'changes', 'pending_approval', 'approved', 'accepted', 'sales_order', 'booked'], 'passport' => ['new', 'quotation', 'changes', 'pending_approval', 'approved', 'accepted', 'sales_order', 'booked'], 'verify' => ['new', 'quotation', 'changes', 'pending_approval', 'approved', 'accepted', 'sales_order', 'booked'], 'requirements' => [...$editableRequirementsStages, 'pending_approval', 'approved', 'accepted', 'sales_order', 'booked'], 'book' => ['sales_order'], 'installments' => ['sales_order', 'booked'], 'pay' => ['sales_order', 'booked'], 'close' => ['booked'], 'assign' => ['new', 'quotation', 'changes'], 'save' => ['new', 'quotation', 'changes'], 'save_template' => ['new', 'quotation', 'changes'], 'submit' => ['quotation', 'changes'], 'approve' => ['pending_approval'], 'return' => ['pending_approval'], 'accept' => ['approved'], 'plan' => ['accepted', 'sales_order', 'booked'], 'upload' => ['accepted', 'sales_order', 'booked'], 'confirm' => ['accepted', 'sales_order', 'booked'], 'reject' => ['accepted', 'sales_order', 'booked'], 'followup' => ['new', 'quotation', 'changes', 'pending_approval', 'approved', 'accepted', 'sales_order'], 'lose' => ['new', 'quotation', 'changes', 'pending_approval', 'approved', 'accepted'], 'reopen' => ['lost']];
            if (! in_array($trip->stage, $allowed[$action], true)) {
                throw ValidationException::withMessages(['action' => 'This action is not available at the current stage.']);
            }
            $advancesLead = in_array($action, ['save', 'submit', 'approve', 'accept'], true)
                || ($action === 'confirm' && ! $trip->order_code);
            if ($advancesLead && blank($trip->nationality)) {
                throw ValidationException::withMessages(['nationality' => 'Save the lead nationality in Trip requirements before continuing.']);
            }
            if (in_array($action, ['book', 'installments', 'pay'], true)) {
                $input = $request->validate(['line' => 'required|integer|min:0']);
                $program = $trip->program;
                $line = $input['line'];
                abort_unless(isset($program[$line]), 404);
                if ($action === 'book') {
                    abort_if(($program[$line]['status'] ?? '') === 'booked', 409);
                    $data = $request->validate(['vendor' => 'required|string|max:255', 'cost_cents' => 'required|integer|min:1|max:100000000000', 'confirmation' => 'required|string|max:255', 'due' => 'required|date_format:Y-m-d']);
                    $vendor = Vendor::firstOrCreate(['name' => $data['vendor']], ['type' => $program[$line]['kind'] === 'hotel' ? 'Hotel' : 'Activity']);
                    Vendor::lockForUpdate()->findOrFail($vendor->id);
                    $program[$line] = [...$program[$line], ...$data, 'status' => 'booked', 'bill_code' => 'BILL-'.$trip->id.'-'.($line + 1), 'booked_at' => now()->toIso8601String(), 'installments' => [['amount_cents' => (int) $data['cost_cents'], 'due' => $data['due'], 'paid' => false]]];
                } else {
                    abort_unless(($program[$line]['status'] ?? '') === 'booked', 409);
                    if ($action === 'installments') {
                        $data = $request->validate(['installments' => 'required|array|min:1|max:30', 'installments.*' => 'array:amount_cents,due', 'installments.*.amount_cents' => 'required|integer|min:1', 'installments.*.due' => 'required|date_format:Y-m-d']);
                        if (array_sum(array_column($data['installments'], 'amount_cents')) !== (int) $program[$line]['cost_cents']) {
                            throw ValidationException::withMessages(['installments' => 'Installments must equal the vendor bill total.']);
                        }
                        foreach ($program[$line]['installments'] as $key => $existing) {
                            if ($existing['paid']) {
                                if (! isset($data['installments'][$key]) || (int) $data['installments'][$key]['amount_cents'] !== (int) $existing['amount_cents'] || $data['installments'][$key]['due'] !== $existing['due']) {
                                    throw ValidationException::withMessages(['installments' => 'Paid batches cannot be changed or removed.']);
                                }
                            }
                        }
                        $program[$line]['installments'] = array_map(fn (array $row, int $key): array => ($program[$line]['installments'][$key]['paid'] ?? false) ? $program[$line]['installments'][$key] : [...$row, 'paid' => false], $data['installments'], array_keys($data['installments']));
                    } else {
                        $data = $request->validate(['installment' => 'required|integer|min:0']);
                        $i = $data['installment'];
                        abort_unless(isset($program[$line]['installments'][$i]), 404);
                        abort_if($program[$line]['installments'][$i]['paid'], 409);
                        $program[$line]['installments'][$i]['paid'] = true;
                        $program[$line]['installments'][$i]['paid_at'] = now()->toIso8601String();
                    }
                }
                $trip->program = $program;
                if (collect($program)->every(fn (array $row): bool => ($row['status'] ?? '') === 'booked')) {
                    $trip->stage = 'booked';
                }
            }
            if ($action === 'close') {
                if (! $trip->departure || $trip->departure >= now()->toDateString() || ! $this->allPaid($trip)) {
                    throw ValidationException::withMessages(['action' => 'The trip must be over, all customer payments confirmed, and all vendor bills paid before closing.']);
                }
                $trip->stage = 'completed';
                $trip->customer_code ??= 'C-'.$trip->id;
            }
            if ($action === 'travelers') {
                $data = $request->validate(['travelers' => 'required|array|min:1|max:100', 'travelers.*' => 'array:id,name,relation,age,phone,nationality,passport_number,passport_expiry,notes', 'travelers.*.id' => 'nullable|uuid|distinct', 'travelers.*.name' => 'required|string|max:255', 'travelers.*.relation' => ['required', Rule::in(['Main client', 'Spouse', 'Child', 'Companion'])], 'travelers.*.age' => 'required|integer|min:0|max:110', 'travelers.*.phone' => 'nullable|string|max:50', 'travelers.*.nationality' => 'nullable|string|max:100', 'travelers.*.passport_number' => 'nullable|string|max:100', 'travelers.*.passport_expiry' => 'nullable|date_format:Y-m-d', 'travelers.*.notes' => 'nullable|string|max:2000']);
                $existing = collect($trip->travelers ?? [])->keyBy('id');
                $travelers = [];
                foreach ($data['travelers'] as $traveler) {
                    $old = ! empty($traveler['id']) ? $existing->get($traveler['id']) : null;
                    abort_if(! empty($traveler['id']) && ! $old, 422);
                    $status = $old['status'] ?? 'Pending';
                    foreach (['name', 'relation', 'age', 'phone', 'nationality', 'passport_number', 'passport_expiry', 'notes'] as $field) {
                        if (($old[$field] ?? null) !== ($traveler[$field] ?? null)) {
                            $status = 'Pending';
                        }
                    }
                    $travelers[] = [...$traveler, 'id' => $old['id'] ?? (string) Str::uuid(), 'status' => $status, 'passport_path' => $old['passport_path'] ?? null, 'passport_name' => $old['passport_name'] ?? null];
                }
                $trip->travelers = $travelers;
                $trip->adults = max(1, collect($travelers)->where('age', '>=', 12)->count());
                $trip->children = collect($travelers)->where('age', '<', 12)->count();
            }
            if (in_array($action, ['passport', 'verify'], true)) {
                $data = $request->validate(['traveler' => 'required|uuid']);
                $travelers = $trip->travelers ?? [];
                $index = collect($travelers)->search(fn (array $row): bool => $row['id'] === $data['traveler']);
                abort_if($index === false, 404);
                if ($action === 'passport') {
                    $request->validate(['passport' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240']);
                    $path = $request->file('passport')->store('passports', 'local');
                    abort_unless($path, 500);
                    $travelers[$index]['passport_path'] = $path;
                    $travelers[$index]['passport_name'] = $request->file('passport')->getClientOriginalName();
                    $travelers[$index]['status'] = 'Pending';
                } else {
                    $travelers[$index]['status'] = $travelers[$index]['status'] === 'Verified' ? 'Pending' : 'Verified';
                }
                $trip->travelers = $travelers;
            }
            if ($action === 'requirements') {
                $requirementsEditable = in_array($trip->stage, $editableRequirementsStages, true);
                if (! $requirementsEditable && $request->except(['action', 'nationality', '_token']) !== []) {
                    throw ValidationException::withMessages(['action' => 'Only nationality can be updated at the current stage.']);
                }
                $data = $request->validate(['nationality' => 'required|string|max:100']);
                if ($requirementsEditable) {
                    $data += $request->validate(['interest' => 'nullable|string|max:255', 'destination' => 'required|string|max:255', 'arrival' => 'required|date_format:Y-m-d', 'departure' => 'required|date_format:Y-m-d|after:arrival', 'price_cents' => 'sometimes|required|integer|min:0|max:100000000000', 'budget_cents' => 'required|integer|min:0|max:100000000000', 'hotel_level' => ['required', Rule::in(['5 Stars Luxury', '4 Stars Superior', 'Boutique / Nile Cruise'])], 'notes' => 'nullable|string|max:10000']);
                    $data += $request->validate([
                        'itinerary' => 'sometimes|array|list|max:365',
                        'itinerary.*' => 'array:city,title,description,meals',
                        'itinerary.*.city' => 'present|nullable|string|max:150',
                        'itinerary.*.title' => 'present|nullable|string|max:255',
                        'itinerary.*.description' => 'present|nullable|string|max:5000',
                        'itinerary.*.meals' => 'present|nullable|string|max:255',
                    ]);
                    foreach ($trip->program ?? [] as $line) {
                        if ($line['date'] < $data['arrival'] || $line['date'] > $data['departure'] || (! empty($line['end']) && $line['end'] > $data['departure'])) {
                            throw ValidationException::withMessages(['arrival' => 'Trip dates must contain all existing program services.']);
                        }
                    }
                }
                $trip->forceFill($data);
            }
            if (in_array($action, ['assign', 'reopen'], true)) {
                $data = $request->validate(['owner_id' => ['required', Rule::exists('users', 'id')->whereIn('role', AccessRole::keysFor('rep'))->where('active', true)]]);
                $trip->owner_id = $data['owner_id'];
                $trip->assigned_at = now();
                if ($action === 'reopen') {
                    $trip->stage = $trip->program ? 'quotation' : 'new';
                    $trip->payments = null;
                    $trip->manager_note = null;
                }
            }
            if ($action === 'save') {
                if (! $trip->arrival || ! $trip->departure) {
                    throw ValidationException::withMessages(['program' => 'Save the arrival and departure dates in Trip requirements before saving a program.']);
                }
                $data = $request->validate([
                    'price_cents' => 'required|integer|min:1|max:100000000000', 'notes' => 'nullable|string|max:10000',
                    'program' => 'required|array|min:1|max:100', 'program.*' => 'array:kind,city,name,date,end,rooms,room_list,pax,note,hotel_supplements,manual_estimate_cents,custom_catalog',
                    'program.*.kind' => ['required', Rule::in(['hotel', 'activity'])], 'program.*.city' => 'required|string|max:100',
                    'program.*.name' => 'required|string|max:255', 'program.*.date' => 'required|date_format:Y-m-d',
                    'program.*.end' => 'nullable|date_format:Y-m-d', 'program.*.rooms' => 'nullable|string|max:1000',
                    'program.*.room_list' => 'sometimes|array|list|max:30',
                    'program.*.room_list.*' => 'array:category,type',
                    'program.*.room_list.*.category' => 'required|string|max:100',
                    'program.*.room_list.*.type' => 'required|string|max:80',
                    'program.*.hotel_supplements' => 'sometimes|array|list|max:50',
                    'program.*.hotel_supplements.*' => 'required|string|max:255',
                    'program.*.manual_estimate_cents' => 'nullable|integer|min:0|max:1000000000',
                    'program.*.custom_catalog' => 'sometimes|boolean',
                    'program.*.pax' => 'required|integer|min:1|max:1000', 'program.*.note' => 'nullable|string|max:2000',
                ]);
                foreach ($data['program'] as $line) {
                    if ($line['date'] < $trip->arrival || $line['date'] > $trip->departure || ($line['kind'] === 'hotel' && (empty($line['end']) || $line['end'] <= $line['date'] || $line['end'] > $trip->departure || empty($line['rooms'])))) {
                        throw ValidationException::withMessages(['program' => 'Services must fall within the trip dates. Hotels require rooms and a checkout after check-in.']);
                    }
                }
                $trip->forceFill($data);
                $trip->stage = 'quotation';
            }
            if ($action === 'save_template') {
                $data = $request->validate([
                    'template_name' => 'required|string|max:120|unique:trip_program_templates,name',
                    'program' => 'required|array|min:1|max:100',
                    'program.*' => 'array:kind,city,name,date,end,rooms,room_list,pax,note,hotel_supplements,manual_estimate_cents,custom_catalog',
                    'program.*.kind' => ['required', Rule::in(['hotel', 'activity'])],
                    'program.*.city' => 'required|string|max:100',
                    'program.*.name' => 'required|string|max:255',
                    'program.*.date' => 'required|date_format:Y-m-d',
                    'program.*.end' => 'nullable|date_format:Y-m-d',
                    'program.*.rooms' => 'nullable|string|max:1000',
                    'program.*.room_list' => 'sometimes|array|list|max:30',
                    'program.*.room_list.*' => 'array:category,type',
                    'program.*.room_list.*.category' => 'required|string|max:100',
                    'program.*.room_list.*.type' => 'required|string|max:80',
                    'program.*.hotel_supplements' => 'sometimes|array|list|max:50',
                    'program.*.hotel_supplements.*' => 'required|string|max:255',
                    'program.*.manual_estimate_cents' => 'nullable|integer|min:0|max:1000000000',
                    'program.*.custom_catalog' => 'sometimes|boolean',
                    'program.*.pax' => 'required|integer|min:1|max:1000',
                    'program.*.note' => 'nullable|string|max:2000',
                ]);
                TripProgramTemplate::create([
                    'created_by' => $request->user()->id,
                    'name' => $data['template_name'],
                    'program' => $data['program'],
                ]);
            }
            if ($action === 'submit') {
                if ($request->has('price_cents')) {
                    Gate::authorize('trips.quotations.update');
                    $trip->forceFill($request->validate([
                        'price_cents' => 'required|integer|min:1|max:100000000000',
                    ]));
                }
                if (! $trip->owner_id || ! $trip->program || $trip->price_cents < 1) {
                    throw ValidationException::withMessages(['action' => 'Assign a rep and save a complete program and price first.']);
                }
                $trip->stage = 'pending_approval';
                $trip->manager_note = null;
            }
            if ($action === 'approve') {
                $trip->stage = 'approved';
            }
            if ($action === 'return') {
                $note = $request->validate(['note' => 'required|string|max:5000'])['note'];
                $trip->stage = 'changes';
                $trip->manager_note = $note;
                $trip->record($request->user(), $note);
            }
            if ($action === 'followup') {
                if (! $trip->canTrackFollowUps()) {
                    throw ValidationException::withMessages(['action' => 'Follow-ups are available for assigned leads before the down payment is confirmed.']);
                }
                $data = $request->validate([
                    'note' => 'required|string|max:5000',
                    'channel' => ['nullable', Rule::in(['Call', 'WhatsApp', 'Email', 'Meeting'])],
                    'outcome' => 'nullable|string|max:255',
                    'next_date' => 'nullable|date_format:Y-m-d',
                    'next_step' => 'nullable|string|max:255',
                ]);
                $trip->record($request->user(), $data['note'], ['followup' => Arr::except($data, ['note'])]);
            }
            if ($action === 'lose') {
                abort_unless($trip->owner_id && ! $trip->order_code, 409);
                if (collect($trip->payments ?? [])->contains(fn (array $payment): bool => $payment['status'] !== 'due')) {
                    throw ValidationException::withMessages(['action' => 'Resolve the submitted payments before marking this lead as lost.']);
                }
                $data = $request->validate([
                    'reason' => ['required', Rule::in(['Price too high', 'Booked with another company', 'No reply from client', 'Changed travel plans', 'Budget too low', 'Dates not available', 'Other'])],
                    'note' => 'nullable|string|max:5000',
                ]);
                $trip->stage = 'lost';
                $trip->record($request->user(), 'Marked the lead as lost — '.$data['reason'], ['lost' => $data]);
            }
            if ($action === 'accept') {
                $first = (int) round($trip->price_cents * .3);
                $second = (int) round($trip->price_cents * .4);
                $trip->payments = [
                    ['label' => 'Down payment', 'amount_cents' => $first, 'due' => now()->addDays(3)->toDateString(), 'status' => 'due'],
                    ['label' => 'Second batch', 'amount_cents' => $second, 'due' => max(now()->addDays(10)->toDateString(), date('Y-m-d', strtotime($trip->arrival.' -30 days'))), 'status' => 'due'],
                    ['label' => 'Third batch', 'amount_cents' => $trip->price_cents - $first - $second, 'due' => date('Y-m-d', strtotime($trip->arrival.' -7 days')), 'status' => 'due'],
                ];
                $trip->stage = 'accepted';
            }
            if (in_array($action, ['plan', 'upload', 'confirm', 'reject'], true)
                && ($request->has('payment_revision') || ($action === 'plan' && $request->has('removed_payments')))) {
                $revision = $request->validate(['payment_revision' => 'required|string|size:64'])['payment_revision'];
                if ($revision !== $this->paymentRevision($trip)) {
                    throw ValidationException::withMessages(['payment' => 'Payments changed. Review the updated payment plan and try again.']);
                }
            }
            if ($action === 'plan') {
                $data = $request->validate([
                    'payments' => 'required|array|list|min:1|max:30',
                    'payments.*' => 'array:label,amount_cents,due',
                    'payments.*.label' => 'required|string|max:100',
                    'payments.*.amount_cents' => 'required|integer|min:1',
                    'payments.*.due' => 'required|date_format:Y-m-d',
                    'removed_payments' => 'sometimes|array|list|max:30',
                    'removed_payments.*' => 'required|integer|min:0|distinct',
                ]);
                if (array_sum(array_column($data['payments'], 'amount_cents')) !== $trip->price_cents) {
                    throw ValidationException::withMessages(['payments' => 'Payment amounts must equal the trip price.']);
                }
                $remainingPayments = $trip->payments ?? [];
                foreach ($data['removed_payments'] ?? [] as $index) {
                    if (($remainingPayments[$index]['status'] ?? null) !== 'due') {
                        throw ValidationException::withMessages(['removed_payments' => 'Only existing due batches can be removed.']);
                    }
                    unset($remainingPayments[$index]);
                }
                $payments = array_map(fn (array $payment): array => [...$payment, 'amount_cents' => (int) $payment['amount_cents'], 'status' => 'due'], $data['payments']);
                foreach (array_values($remainingPayments) as $index => $existing) {
                    if ($existing['status'] === 'due') {
                        continue;
                    }
                    $submitted = $payments[$index] ?? null;
                    if (! $submitted || $submitted['label'] !== $existing['label'] || $submitted['amount_cents'] !== (int) $existing['amount_cents'] || $submitted['due'] !== $existing['due']) {
                        throw ValidationException::withMessages(['payments' => 'Submitted or confirmed batches cannot be changed or removed.']);
                    }
                    $payments[$index] = $existing;
                }
                $trip->payments = $payments;
            }
            if (in_array($action, ['upload', 'confirm', 'reject'], true)) {
                $data = $request->validate(['payment' => 'required|integer|min:0']);
                $payments = $trip->payments;
                $index = $data['payment'];
                abort_unless(isset($payments[$index]), 404);
                if ($action === 'upload') {
                    abort_unless($payments[$index]['status'] === 'due', 409);
                    $request->validate(['proof' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240']);
                    $file = $request->file('proof');
                    $path = $file->store('payment-proofs', 'local');
                    abort_unless($path, 500);
                    $payments[$index]['proof'] = $path;
                    $payments[$index]['proof_name'] = Str::limit($file->getClientOriginalName(), 255, '');
                    $payments[$index]['status'] = 'uploaded';
                } else {
                    abort_unless($action === 'confirm' ? in_array($payments[$index]['status'], ['due', 'uploaded'], true) : $payments[$index]['status'] === 'uploaded', 409);
                    $payments[$index]['status'] = $action === 'confirm' ? 'confirmed' : 'due';
                    if ($action === 'reject') {
                        unset($payments[$index]['proof'], $payments[$index]['proof_name']);
                    }
                    if ($action === 'confirm') {
                        $payments[$index]['confirmed_at'] = now()->toIso8601String();
                        if (! $trip->order_code) {
                            $trip->order_code = 'SO-'.now()->format('Y').'-'.$trip->id;
                            $trip->invoice_code = 'INV-'.now()->format('Y').'-'.$trip->id;
                            $trip->stage = 'sales_order';
                        }
                    }
                }
                $trip->payments = $payments;
            }
            $trip->record($request->user(), ucfirst($action).' completed.');
            $trip->save();
        });

        $messages = ['assign' => 'Lead assigned successfully. The sales representative can now access the file.', 'requirements' => 'Trip requirements saved.', 'travelers' => 'Traveler details saved and traveler counts updated.', 'passport' => 'Passport uploaded. Waiting for verification.', 'verify' => 'Passport verification status updated.', 'save' => 'Trip program saved.', 'submit' => 'Quotation sent to the Sales Manager for approval.', 'approve' => 'Quotation approved and returned to Sales.', 'return' => 'Quotation returned to Sales with your notes.', 'accept' => 'Client acceptance recorded and payment plan created.', 'plan' => 'Payment plan saved.', 'upload' => 'Payment proof uploaded. Waiting for Accounting.', 'confirm' => 'Payment confirmed successfully.', 'reject' => 'Payment proof rejected. Sales can upload a replacement.', 'book' => 'Service booked and vendor bill created.', 'installments' => 'Vendor installments saved.', 'pay' => 'Vendor payment recorded successfully.', 'close' => 'Trip closed and moved to Confirmed Trips.', 'followup' => 'Follow-up saved.', 'lose' => 'Lead marked as lost.', 'reopen' => 'Lead reopened and assigned.'];
        Inertia::flash('toast', ['type' => 'success', 'message' => $messages[$request->string('action')->toString()] ?? 'Changes saved successfully.']);

        return back();
    }

    public function passport(Request $request, Trip $trip, string $traveler): StreamedResponse
    {
        Gate::authorize('trips.file.download_passport');
        $this->access($request, $trip);
        $row = collect($trip->travelers ?? [])->firstWhere('id', $traveler);
        $path = $row['passport_path'] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path);
    }

    public function proof(Request $request, Trip $trip, int $payment): StreamedResponse
    {
        $this->access($request, $trip);
        Gate::authorize('trips.payments.download_proof');
        $path = $trip->payments[$payment]['proof'] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path);
    }
}
