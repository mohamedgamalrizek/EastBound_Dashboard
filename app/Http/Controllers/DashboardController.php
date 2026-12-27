<?php

namespace App\Http\Controllers;

use App\Actions\AccessMatrix;
use App\Models\AccessRole;
use App\Models\PartnerBooking;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if (! $user->can('dashboard.view')) {
            $landing = AccessMatrix::landing($user);
            abort_unless($landing, 403, 'Your role has no pages assigned.');

            return redirect()->to($landing);
        }
        $role = $user->workflowRole() === 'ceo' ? 'gm' : $user->workflowRole();
        if ($role === 'b2b' && $user->can('partner.packages.view')) {
            return to_route('b2b.index', ['view' => 'packages']);
        }
        $query = Trip::with('owner:id,name');
        if ($role === 'rep') {
            $query->where('owner_id', $request->user()->id);
        }
        if (in_array($role, ['b2bsales', 'b2bmanager', 'b2b'], true)) {
            $query->whereRaw('1=0');
        }
        $trips = $query->get();
        $tasks = [];
        $today = now()->toDateString();
        $soon = now()->addDays(14)->toDateString();
        $money = fn (int $cents): string => '$'.number_format($cents / 100, 2);
        $add = function (Trip $trip, string $tag, string $color, string $description, bool $assign = false) use (&$tasks): void {
            $tasks[] = ['key' => 'trip-'.$trip->id.'-'.count($tasks), 'id' => $trip->id, 'name' => $trip->name, 'reference' => $trip->order_code ? 'SO '.$trip->order_code : 'L-'.$trip->id, 'stage' => $trip->stage, 'tag' => $tag, 'color' => $color, 'description' => $description, 'assign' => $assign, 'url' => route('trips.show', $trip)];
        };
        $revenue = 0;
        $cost = 0;
        $costedSales = 0;
        $receivables = 0;
        $payables = 0;
        $overdue = 0;
        $orders = 0;
        foreach ($trips as $trip) {
            $program = collect($trip->program ?? []);
            $payments = collect($trip->payments ?? []);
            $booked = $program->where('status', 'booked');
            $tripCost = (int) $booked->sum('cost_cents');
            $received = (int) $payments->where('status', 'confirmed')->sum('amount_cents');
            if ($trip->order_code) {
                $orders++;
                $revenue += $trip->price_cents;
                $cost += $tripCost;
                if ($tripCost > 0) {
                    $costedSales += $trip->price_cents;
                }$receivables += max(0, $trip->price_cents - $received);
            }
            if ($role === 'rep') {
                $texts = ['new' => ['New lead', 'new', 'Assigned to you by the Sales Manager — contact the client and build the trip program.'], 'quotation' => ['Draft', 'amber', 'Finish the trip program and the trip price, then submit to the Sales Manager.'], 'changes' => ['Returned', 'red', 'Sales Manager: '.$trip->manager_note], 'approved' => ['Approved', 'purple', 'Export the quotation and send it to the client, then record the acceptance.']];
                if (isset($texts[$trip->stage])) {
                    $add($trip, ...$texts[$trip->stage]);
                }
                if (in_array($trip->stage, ['accepted', 'sales_order', 'booked'], true)) {
                    foreach ($payments->where('status', 'due') as $payment) {
                        if ($trip->stage === 'accepted' || $payment['due'] <= $soon) {
                            $late = $payment['due'] < $today;
                            $add($trip, $late ? 'Payment overdue' : 'Payment due', $late ? 'red' : 'amber', $payment['label'].' '.$money($payment['amount_cents']).' due '.$payment['due'].' — collect and upload the transfer proof.');
                        }
                    }
                }
            }
            if ($role === 'manager' && ! $trip->owner_id) {
                $add($trip, 'Assign lead', 'new', 'From '.($trip->source ?: 'website').' · '.$trip->language.' · '.$trip->adults.' travelers — suggested team: '.$trip->language.' Sales', true);
            }
            if (in_array($role, ['manager', 'gm'], true) && $trip->stage === 'pending_approval') {
                $add($trip, 'Approval', 'blue', 'Submitted by '.($trip->owner?->name ?? '—').' · '.$program->count().' services · selling '.$money($trip->price_cents));
            }
            if ($role === 'accounting') {
                foreach ($payments->where('status', 'uploaded') as $payment) {
                    $add($trip, 'Verify payment', 'blue', $payment['label'].' '.$money($payment['amount_cents']).' — proof waiting for verification. '.($trip->stage === 'accepted' ? 'Confirming it creates the Sales Order.' : ''));
                }
                $settled = $program->isNotEmpty() && $program->every(fn (array $line): bool => ($line['status'] ?? '') === 'booked' && ! empty($line['installments']) && collect($line['installments'])->every(fn (array $p): bool => $p['paid']));
                if ($trip->stage === 'booked' && $trip->departure < $today && $settled && $payments->isNotEmpty() && $payments->every(fn (array $p): bool => $p['status'] === 'confirmed') && $received >= $trip->price_cents) {
                    $add($trip, 'Ready to close', 'green', 'Trip is over and everything is paid — close it to move it to Confirmed Trips.');
                }
            }
            if (in_array($role, ['reservation', 'gm'], true) && $request->user()->can('seeCost') && ! $request->user()->accessRole?->read_only && $trip->stage !== 'completed') {
                $pendingTravelers = collect($trip->travelers ?? [])->filter(fn (array $traveler): bool => ($traveler['status'] ?? 'Pending') !== 'Verified');
                if ($pendingTravelers->isNotEmpty()) {
                    $add($trip, 'Verify travelers', 'amber', $pendingTravelers->count().' traveler(s) awaiting review — verify traveler details and passport documents.');
                    $tasks[array_key_last($tasks)]['url'] .= '#travelers';
                }
            }
            if ($role === 'reservation' && $trip->stage === 'sales_order') {
                $add($trip, 'Book services', $trip->arrival <= now()->addDays(21)->toDateString() ? 'red' : 'amber', ($program->count() - $booked->count()).' service(s) to book · arrival '.$trip->arrival);
            }
            foreach ($booked as $line) {
                $unpaid = collect($line['installments'] ?? [])->where('paid', false)->sortBy('due');
                if ($unpaid->isEmpty()) {
                    continue;
                }
                $due = $unpaid->first()['due'];
                $balance = (int) $unpaid->sum('amount_cents');
                $payables += $balance;
                if ($due < $today) {
                    $overdue++;
                }
                if (($role === 'accounting' && $due <= $soon) || ($role === 'gm' && $due < $today)) {
                    $add($trip, $due < $today ? 'Vendor overdue' : 'Pay vendor', $due < $today ? 'red' : 'amber', ($line['vendor'] ?? 'Vendor').' — '.$money($balance).' due '.$due.' ('.($line['bill_code'] ?? '').')');
                }
            }
            if ($role === 'gm' && $trip->order_code && $tripCost > 0 && $trip->price_cents > 0 && ($trip->price_cents - $tripCost) / $trip->price_cents < .15) {
                $add($trip, 'Low margin', 'red', 'Margin '.number_format(($trip->price_cents - $tripCost) / $trip->price_cents * 100, 1).'% after reservation costs (below 15%).');
            }
        }
        if (in_array($role, ['gm', 'b2bsales', 'accounting'], true)) {
            $bookings = PartnerBooking::with('user:id,name')->where(fn ($q) => $q->where('status', 'Pending')->orWhere(fn ($q) => $q->where('status', 'Approved')->whereNull('paid_at')))
                ->when($role === 'b2bsales', fn ($q) => $q->where('owner_id', $user->id))->get();
            foreach ($bookings as $booking) {
                $pending = $booking->status === 'Pending';
                if (($pending && ! in_array($role, ['gm', 'b2bsales'], true)) || (! $pending && ($role === 'b2bsales' || ! $booking->pay_due || $booking->pay_due > now()->addDays(7)->toDateString()))) {
                    continue;
                }
                $tag = $pending ? ($booking->tailor_made ? 'Tailor-made request' : 'B2B request') : ($booking->pay_due < $today ? 'B2B overdue' : 'B2B collection');
                $description = $pending
                    ? 'check-in '.$booking->check_in.' · '.$booking->adults.' adults · '.($booking->tailor_made ? 'needs a price' : $money($booking->total_cents))
                    : $money(max(0, $booking->total_cents - $booking->receivedCents())).' due '.$booking->pay_due;
                $tasks[] = ['key' => 'b2b-'.$booking->id, 'id' => null, 'name' => $booking->user->name, 'reference' => $pending ? 'B2B-'.$booking->id : ($booking->invoice_code ?: 'B2B-'.$booking->id), 'stage' => null, 'tag' => $tag, 'color' => $pending ? ($booking->tailor_made ? 'purple' : 'amber') : ($booking->pay_due < $today ? 'red' : 'amber'), 'description' => ($booking->snapshot['title'] ?? 'Package').' · '.$description, 'assign' => false, 'url' => route('b2b.index', ['view' => $pending ? 'bookings' : 'collections', ...($pending ? ['booking' => $booking->id] : ['invoice' => $booking->id])])];
            }
        }
        if (in_array($role, ['gm', 'reservation'], true)) {
            foreach (PartnerBooking::with('user:id,name')->where('status', 'Reservation')->get() as $booking) {
                $tasks[] = ['key' => 'b2b-res-'.$booking->id, 'id' => null, 'name' => $booking->user->name, 'reference' => 'B2B-'.$booking->id, 'stage' => null, 'tag' => 'B2B availability check', 'color' => 'amber', 'description' => ($booking->snapshot['title'] ?? 'Program').' — check availability & confirm.', 'assign' => false, 'url' => route('b2b.index', ['view' => 'reservation'])];
            }
        }
        $pipeline = [];
        if ($user->can('dashboard.view_pipeline')) {
            foreach (['new' => 'New', 'quotation' => 'Program Draft', 'changes' => 'Returned to Sales', 'pending_approval' => 'Pending Approval', 'approved' => 'Approved', 'accepted' => 'Awaiting Down Payment', 'sales_order' => 'Sales Order', 'booked' => 'Reserved', 'completed' => 'Confirmed Trip'] as $key => $label) {
                $pipeline[] = ['key' => $key, 'label' => $label, 'count' => $trips->where('stage', $key)->count()];
            }
        }

        if ($user->accessRole->matrix_permissions !== null) {
            $tripTasks = [
                'Assign lead' => 'trips.assign.assign', 'Approval' => 'trips.approvals.view',
                'Verify payment' => 'trips.payments.view', 'Payment due' => 'trips.payments.view_plan',
                'Payment overdue' => 'trips.payments.view_plan', 'Ready to close' => 'trips.orders.close',
                'Verify travelers' => 'trips.file.verify_traveler', 'Book services' => 'trips.reservations.view',
                'Vendor overdue' => 'accounting.bills.view', 'Pay vendor' => 'accounting.bills.view',
                'Low margin' => 'trips.file.view_costs',
            ];
            $b2bTasks = [
                'B2B request' => 'b2b.bookings.view', 'Tailor-made request' => 'b2b.bookings.view', 'B2B overdue' => 'b2b.collections.view',
                'B2B collection' => 'b2b.collections.view', 'B2B availability check' => 'b2b.reservation.view',
            ];
            $tasks = array_values(array_filter($tasks, function (array $task) use ($user, $tripTasks, $b2bTasks): bool {
                if ($task['id'] === null) {
                    return isset($b2bTasks[$task['tag']]) && $user->can($b2bTasks[$task['tag']]);
                }

                return $user->can('trips.file.view')
                    && (! isset($tripTasks[$task['tag']]) || $user->can($tripTasks[$task['tag']]));
            }));
        }

        return Inertia::render('Dashboard', ['tasks' => $tasks, 'pipeline' => $pipeline, 'metrics' => $user->can('dashboard.view_financial') ? ['revenue' => $revenue, 'orders' => $orders, 'profit' => $costedSales - $cost, 'margin' => $costedSales ? round(($costedSales - $cost) / $costedSales * 100, 1) : 0, 'receivables' => $receivables, 'payables' => $payables, 'overdue' => $overdue] : null, 'reps' => $role === 'manager' && $user->can('trips.assign.assign') ? User::whereIn('role', AccessRole::keysFor('rep'))->where('active', true)->get(['id', 'name', 'team']) : []]);
    }
}
