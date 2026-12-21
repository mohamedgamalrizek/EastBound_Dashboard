<?php

namespace App\Http\Controllers;

use App\Models\CompanyExpense;
use App\Models\Trip;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LeadTrashController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('trips.trash.view');

        return Inertia::render('DeletedLeads', [
            'leads' => Trip::onlyTrashed()->with('owner:id,name')
                ->when($request->user()->workflowRole() === 'rep', fn ($query) => $query->where('owner_id', $request->user()->id))
                ->orderByDesc('deleted_at')->orderByDesc('id')
                ->paginate(25, ['id', 'name', 'website', 'stage', 'owner_id', 'deleted_at'])
                ->through(fn (Trip $trip): array => [...$trip->toArray(), 'owner_name' => $trip->owner?->name]),
        ]);
    }

    public function destroy(Request $request, Trip $trip): RedirectResponse
    {
        Gate::authorize('trips.leads.delete');

        DB::transaction(function () use ($request, $trip): void {
            $lead = Trip::lockForUpdate()->findOrFail($trip->id);
            $this->authorizeOwner($request, $lead);
            $this->ensureRemovable($lead);
            $lead->record($request->user(), 'Moved to Deleted Leads.');
            $lead->save();
            $lead->delete();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lead moved to Deleted Leads.']);

        return $this->leaveLead($request);
    }

    public function restore(Request $request, int $lead): RedirectResponse
    {
        Gate::authorize('trips.trash.restore');
        DB::transaction(function () use ($request, $lead): void {
            $trip = Trip::onlyTrashed()->lockForUpdate()->findOrFail($lead);
            $this->authorizeOwner($request, $trip);
            $trip->record($request->user(), 'Restored from Deleted Leads.');
            $trip->restore();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lead restored to its original stage.']);

        return $this->leaveLead($request);
    }

    public function purge(Request $request, int $lead): RedirectResponse
    {
        Gate::authorize('trips.trash.delete_permanently');

        $attachments = DB::transaction(function () use ($request, $lead): array {
            $trip = Trip::onlyTrashed()->lockForUpdate()->findOrFail($lead);
            $this->authorizeOwner($request, $trip);
            $this->ensureRemovable($trip);
            $files = [...array_column($trip->travelers ?? [], 'passport_path'), ...array_column($trip->payments ?? [], 'proof')];
            DB::table('notifications')->where('data->resource', 'trip')->where('data->subject_id', $trip->id)->delete();
            $trip->forceDelete();

            return array_values(array_unique(array_filter($files, fn ($path): bool => is_string($path) && $path !== '')));
        });

        Storage::disk('local')->delete($attachments);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lead permanently deleted.']);

        return $this->leaveLead($request);
    }

    private function ensureRemovable(Trip $trip): void
    {
        if (! $trip->canMoveToLeadTrash() || CompanyExpense::where('trip_id', $trip->id)->exists()) {
            throw ValidationException::withMessages(['lead' => 'Only leads without an accepted quotation, booking or financial records can be deleted.']);
        }
    }

    private function authorizeOwner(Request $request, Trip $trip): void
    {
        abort_if($request->user()->workflowRole() === 'rep' && $trip->owner_id !== $request->user()->id, 404);
    }

    private function leaveLead(Request $request): RedirectResponse
    {
        return $request->user()->can('trips.trash.view') ? to_route('trips.trash.index') : to_route('dashboard');
    }
}
