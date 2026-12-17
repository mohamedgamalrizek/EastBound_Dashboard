<?php

namespace App\Http\Controllers;

use App\Models\CompanyExpense;
use App\Models\PartnerBooking;
use App\Models\Trip;
use App\Models\Vendor;
use App\Models\VendorTransaction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountingController extends Controller
{
    public function index(Request $request): Response
    {
        $view = $request->string('view', 'invoices')->toString();
        abort_unless(in_array($view, ['invoices', 'receivables', 'vendors', 'bills', 'payables', 'expenses', 'report'], true), 404);
        Gate::authorize('accounting.'.$view.'.view');
        $financial = $view !== 'vendors' || $request->user()->can('accounting.vendors.view_financial');
        $tripData = $financial && $view !== 'expenses';
        $vendorData = $financial && in_array($view, ['vendors', 'bills', 'payables', 'report'], true);
        $canSeeTripExtras = $financial && in_array($view, ['invoices', 'report'], true);
        $extras = $canSeeTripExtras ? CompanyExpense::whereNotNull('trip_id')->get(['id', 'trip_id', 'date', 'description', 'vendor', 'amount_cents', 'receipt_name'])->groupBy('trip_id') : collect();
        $trips = $tripData ? Trip::with('owner:id,name')->whereNotNull('order_code')
            ->when($request->user()->workflowRole() === 'rep', fn ($query) => $query->where('owner_id', $request->user()->id))
            ->get()->map(function (Trip $trip) use ($extras, $vendorData): array {
                $data = $trip->only(['id', 'name', 'email', 'phone', 'country', 'website', 'destination', 'arrival', 'departure', 'adults', 'children', 'stage', 'price_cents', 'order_code', 'invoice_code', 'customer_code', 'program']);
                if (! $vendorData) {
                    $data['program'] = collect($trip->program ?? [])->map(fn (array $line): array => Arr::only($line, ['name', 'kind', 'city', 'date', 'end', 'rooms', 'status']))->all();
                }
                $data['extras'] = ($extras[$trip->id] ?? collect())->all();
                $data['owner_name'] = $trip->owner?->name;
                $data['payments'] = collect($trip->payments ?? [])->map(fn (array $p): array => Arr::except($p, ['proof']))->all();
                $data['invoice_date'] = collect($data['payments'])->where('status', 'confirmed')->min('confirmed_at');

                return $data;
            }) : [];

        return Inertia::render('Accounting', [
            'view' => $view, 'trips' => $trips,
            'vendors' => $vendorData || $view === 'vendors' ? Vendor::orderBy('name')->get() : [],
            'transactions' => $vendorData ? VendorTransaction::orderBy('date')->get() : [],
            'expenses' => in_array($view, ['expenses', 'report'], true) ? CompanyExpense::whereNull('trip_id')->latest('date')->get(['id', 'date', 'category', 'description', 'amount_cents', 'receipt_name']) : [],
            'bookings' => in_array($view, ['invoices', 'receivables', 'report'], true) ? PartnerBooking::with('user:id,name')->where('status', 'Approved')->get(['id', 'user_id', 'snapshot', 'total_cents', 'cost_cents', 'invoice_code', 'pay_due', 'approved_at', 'paid_at', 'payments'])->map(fn (PartnerBooking $booking): array => [...$booking->toArray(), 'payments' => collect($booking->payments ?? [])->map(fn (array $payment): array => Arr::except($payment, ['receipt_path']))->all(), 'received_cents' => $booking->receivedCents(), 'remaining_cents' => max(0, $booking->total_cents - $booking->receivedCents())]) : [],
            'today' => now()->toDateString(), 'selectedVendorId' => $request->filled('vendor') ? $request->integer('vendor') : null,
        ]);
    }

    public function vendor(Request $request): RedirectResponse
    {
        Gate::authorize($request->filled('id') ? 'accounting.vendors.update' : 'accounting.vendors.create');
        $vendor = $request->filled('id') ? Vendor::findOrFail($request->integer('id')) : new Vendor;
        $data = $request->validate(['name' => ['required', 'string', 'max:255', Rule::unique('vendors')->ignore($vendor)], 'type' => ['required', Rule::in(['Hotel', 'B2B Agency', 'Transport', 'Activity', 'Guide', 'Other'])], 'country' => 'nullable|string|max:100', 'contact' => 'nullable|string|max:255']);
        if ($vendor->exists) {
            unset($data['name']);
        }
        $vendor->forceFill($data)->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Vendor saved.']);

        return back();
    }

    public function transaction(Request $request, Vendor $vendor): RedirectResponse
    {
        Gate::authorize('accounting.vendors.create_transaction');
        $data = $request->validate(['type' => ['required', Rule::in(['Advance paid to vendor', 'Refund due from vendor', 'Refund received from vendor'])], 'amount_cents' => 'required|integer|min:1|max:100000000000', 'date' => 'required|date_format:Y-m-d|before_or_equal:today', 'note' => 'nullable|string|max:2000']);
        (new VendorTransaction)->forceFill([...$data, 'vendor_id' => $vendor->id, 'user_id' => $request->user()->id])->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Vendor transaction recorded.']);

        return back();
    }

    public function expense(Request $request): RedirectResponse
    {
        Gate::authorize('accounting.expenses.create');
        $data = $request->validate(['trip_id' => 'nullable|integer|exists:trips,id', 'vendor' => 'nullable|string|max:255', 'date' => 'required|date_format:Y-m-d|before_or_equal:today', 'category' => ['required', Rule::in(['Salaries', 'Office rent', 'Office purchases', 'Marketing', 'Utilities & internet', 'Government & licenses', 'Other', 'Trip extra'])], 'description' => 'required|string|max:255', 'amount_cents' => 'required|integer|min:1|max:100000000000', 'receipt' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240']);
        unset($data['receipt']);
        $path = null;
        if ($request->hasFile('receipt')) {
            $path = $request->file('receipt')->store('expense-receipts', 'local');
            abort_unless($path, 500);
            $data['receipt_path'] = $path;
            $data['receipt_name'] = $request->file('receipt')->getClientOriginalName();
        }
        try {
            DB::transaction(function () use ($data, $request): void {
                if (! empty($data['trip_id'])) {
                    $trip = Trip::lockForUpdate()->findOrFail($data['trip_id']);
                    abort_if($request->user()->workflowRole() === 'rep' && $trip->owner_id !== $request->user()->id, 404);
                    abort_unless($trip->order_code && $trip->stage !== 'completed', 409);
                    $data['category'] = 'Trip extra';
                    if (! empty($data['vendor'])) {
                        Vendor::firstOrCreate(['name' => $data['vendor']], ['type' => 'Other']);
                    }
                } else {
                    abort_if($data['category'] === 'Trip extra', 422);
                }
                (new CompanyExpense)->forceFill([...$data, 'user_id' => $request->user()->id])->save();
            });
        } catch (\Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Company expense added.']);

        return back();
    }

    public function destroyExpense(CompanyExpense $expense): RedirectResponse
    {
        Gate::authorize('accounting.expenses.delete');
        abort_if($expense->trip_id, 403);
        $path = $expense->receipt_path;
        $expense->delete();
        if ($path) {
            Storage::disk('local')->delete($path);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Expense deleted.']);

        return back();
    }

    public function receipt(Request $request, CompanyExpense $expense): StreamedResponse
    {
        Gate::authorize('accounting.expenses.download_receipt');
        if ($expense->trip_id && $request->user()->workflowRole() === 'rep') {
            abort_unless(Trip::whereKey($expense->trip_id)->where('owner_id', $request->user()->id)->exists(), 404);
        }
        abort_unless($expense->receipt_path && Storage::disk('local')->exists($expense->receipt_path), 404);

        return Storage::disk('local')->download($expense->receipt_path, $expense->receipt_name);
    }
}
