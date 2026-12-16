<?php

namespace App\Http\Controllers;

use App\Models\Hotel;
use App\Models\Trip;
use App\Models\Vendor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class HotelController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('hotels.view');

        return Inertia::render('Hotels', ['hotels' => Hotel::orderBy('id')->get()->map(fn (Hotel $hotel): array => [...$hotel->toArray(), 'usage_count' => count($this->usage($hotel))]), 'pendingHotels' => Vendor::where('type', 'Hotel')->whereNotExists(fn ($query) => $query->selectRaw('1')->from('hotels')->whereRaw('LOWER(hotels.name) = LOWER(vendors.name)'))->get(['id', 'name', 'country'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize($request->filled('id') ? 'hotels.update' : 'hotels.create');
        $hotel = $request->filled('id') ? Hotel::findOrFail($request->integer('id')) : new Hotel;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('hotels')->ignore($hotel)],
            'city' => 'required|string|max:100', 'country' => 'required|string|max:100', 'category' => 'required|string|max:100',
            'room_categories' => 'required|array|min:1|max:50', 'room_categories.*' => 'required|string|max:100|distinct',
            'children_policy' => 'nullable|string|max:2000', 'supplements' => 'present|array|max:50',
            'supplements.*' => 'array:name,year', 'supplements.*.name' => 'required|string|max:255', 'supplements.*.year' => 'required|integer|min:2000|max:2200',
        ]);
        DB::transaction(function () use ($hotel, $data): void {
            $vendor = Vendor::whereRaw('LOWER(name) = ?', [mb_strtolower($data['name'])])->where('type', 'Hotel')->lockForUpdate()->first();
            if (! $hotel->exists && ! $vendor) {
                throw ValidationException::withMessages(['name' => 'Choose the hotel from the list (it comes from Vendors).']);
            }
            if ($hotel->exists) {
                $locked = Hotel::lockForUpdate()->findOrFail($hotel->id);
                $usage = $this->usage($locked);
                if ($data['name'] !== $locked->name || ($usage && $data['city'] !== $locked->city)) {
                    throw ValidationException::withMessages(['city' => 'The name comes from Vendors. A hotel used in quotations cannot change city.']);
                }
                foreach (array_diff($locked->room_categories, $data['room_categories']) as $removed) {
                    if (collect($usage)->contains(fn (array $line): bool => str_contains(json_encode($line['rooms'] ?? ''), $removed))) {
                        throw ValidationException::withMessages(['room_categories' => 'This room category is used in a quotation and cannot be removed.']);
                    }
                }
            } elseif (Hotel::whereRaw('LOWER(name) = ?', [mb_strtolower($vendor->name)])->exists()) {
                throw ValidationException::withMessages(['name' => 'This hotel is already in the list.']);
            }
            $hotel->forceFill([...$data, 'children_policy' => ($data['children_policy'] ?? null) ?: 'Not set yet'])->save();
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Hotel catalog updated.']);

        return back();
    }

    private function usage(Hotel $hotel): array
    {
        return Trip::select('program')->get()->flatMap(fn (Trip $trip) => collect($trip->program ?? [])->filter(fn (array $line): bool => ($line['kind'] ?? '') === 'hotel' && ($line['name'] ?? '') === $hotel->name))->all();
    }

    public function destroy(Hotel $hotel): RedirectResponse
    {
        Gate::authorize('hotels.delete');
        if ($this->usage($hotel)) {
            throw ValidationException::withMessages(['hotel' => 'This hotel is used in quotation lines and cannot be deleted.']);
        }
        $hotel->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Hotel removed from the catalog. It stays in Vendors.']);

        return back();
    }

    public function category(Request $request, Hotel $hotel): RedirectResponse
    {
        Gate::authorize('hotels.create_category');
        $data = $request->validate(['category' => 'required|string|max:100']);
        DB::transaction(function () use ($hotel, $data): void {
            $hotel = Hotel::lockForUpdate()->findOrFail($hotel->id);
            $hotel->room_categories = array_values(array_unique([...$hotel->room_categories, $data['category']]));
            $hotel->save();
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Room category added.']);

        return back();
    }
}
