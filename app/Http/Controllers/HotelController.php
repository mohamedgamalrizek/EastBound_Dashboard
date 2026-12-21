<?php

namespace App\Http\Controllers;

use App\Models\Hotel;
use App\Models\Trip;
use App\Models\Vendor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class HotelController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('hotels.view');

        return Inertia::render('Hotels', [
            'hotels' => Hotel::orderBy('id')->get()->map(fn (Hotel $hotel): array => $this->catalogHotel($hotel)),
            'pendingHotels' => Gate::allows('hotels.create')
                ? Vendor::where('type', 'Hotel')->whereNotExists(fn ($query) => $query->selectRaw('1')->from('hotels')->whereRaw('LOWER(hotels.name) = LOWER(vendors.name)'))->get(['id', 'name', 'country'])
                : [],
            'activities' => DB::table('activity_rates')->orderBy('city')->orderBy('id')->get(),
            'today' => today()->toDateString(),
        ]);
    }

    public function show(Hotel $hotel): Response
    {
        Gate::authorize('hotels.view');

        $vendorId = Gate::allows('accounting.vendors.view')
            ? Vendor::whereRaw('LOWER(name) = ?', [mb_strtolower($hotel->name)])->orderBy('id')->value('id')
            : null;

        return Inertia::render('Hotels', [
            'hotel' => [...$this->catalogHotel($hotel), 'usage_count' => count($this->usage($hotel)), 'vendor_id' => $vendorId],
            'today' => today()->toDateString(),
        ]);
    }

    private function catalogHotel(Hotel $hotel): array
    {
        return [...$hotel->toArray(), 'room_types' => $hotel->room_types ?? Hotel::ROOM_TYPES, 'rate_periods' => $hotel->rate_periods ?? [], 'supplements' => $hotel->supplements ?? []];
    }

    public function activity(Request $request): RedirectResponse
    {
        Gate::authorize('hotels.update');
        $data = $request->validate([
            'city' => 'required|string|max:100',
            'name' => 'required|string|max:255',
            'cost_cents' => 'required|integer|min:0|max:1000000000',
        ]);
        DB::table('activity_rates')->upsert([$data], ['city', 'name'], ['cost_cents']);

        return back();
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize($request->filled('id') ? 'hotels.update' : 'hotels.create');
        $hotel = $request->filled('id') ? Hotel::findOrFail($request->integer('id')) : new Hotel;
        $creating = ! $hotel->exists;
        if ($creating) {
            $request->mergeIfMissing(['category' => '5 Stars', 'room_categories' => ['Standard Room'], 'supplements' => []]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('hotels')->ignore($hotel)],
            'city' => 'required|string|max:100', 'country' => $creating ? 'sometimes|nullable|string|max:100' : 'required|string|max:100', 'category' => 'required|string|max:100',
            'room_categories' => $creating ? 'required|array|list|min:1|max:50' : 'present|array|list|max:50', 'room_categories.*' => 'required|string|max:100|distinct',
            'children_policy' => 'nullable|string|max:2000', 'supplements' => 'present|array|max:50',
            'supplements.*' => 'array:name,year,basis,date,cost_cents', 'supplements.*.name' => 'required|string|max:255', 'supplements.*.year' => 'nullable|integer|min:2000|max:2200',
            'supplements.*.basis' => 'nullable|in:pp,pp_night,room_night,night', 'supplements.*.date' => 'nullable|date_format:Y-m-d',
            'supplements.*.cost_cents' => 'nullable|integer|min:0|max:1000000000',
            'room_types' => 'sometimes|array|list|max:24',
            'room_types.*' => 'required|array:name,capacity',
            'room_types.*.name' => 'required|string|max:80|distinct:ignore_case',
            'room_types.*.capacity' => 'required|integer|min:1|max:12',
            'rate_periods' => 'sometimes|array|list|max:500',
            'rate_periods.*' => 'required|array:room,season,ranges,rates',
            'rate_periods.*.room' => 'required|string|max:100|in_array:room_categories.*',
            'rate_periods.*.season' => 'nullable|string|max:120',
            'rate_periods.*.ranges' => 'required|array|list|max:30',
            'rate_periods.*.ranges.*' => 'required|array:from,to',
            'rate_periods.*.ranges.*.from' => 'nullable|date_format:Y-m-d',
            'rate_periods.*.ranges.*.to' => 'nullable|date_format:Y-m-d',
            'rate_periods.*.rates' => 'present|array|max:24',
            'rate_periods.*.rates.*' => 'nullable|integer|min:0|max:1000000000',
        ]);
        foreach ($data['rate_periods'] ?? [] as $period) {
            foreach ($period['ranges'] as $range) {
                if (($range['from'] ?? null) && ($range['to'] ?? null) && $range['from'] > $range['to']) {
                    throw ValidationException::withMessages(['rate_periods' => 'A period must end on or after its start date.']);
                }
            }
        }
        DB::transaction(function () use ($hotel, $data): void {
            $vendor = Vendor::whereRaw('LOWER(name) = ?', [mb_strtolower($data['name'])])->where('type', 'Hotel')->lockForUpdate()->first();
            if (! $hotel->exists && ! $vendor) {
                throw ValidationException::withMessages(['name' => 'Choose the hotel from the list (it comes from Vendors).']);
            }
            if ($hotel->exists) {
                $locked = Hotel::lockForUpdate()->findOrFail($hotel->id);
                $removedRooms = array_diff($locked->room_categories, $data['room_categories']);
                $cityChanged = $data['city'] !== $locked->city;
                $usage = $cityChanged || $removedRooms ? $this->usage($locked)->all() : [];
                if ($data['name'] !== $locked->name || ($cityChanged && $usage)) {
                    throw ValidationException::withMessages(['city' => 'The name comes from Vendors. A hotel used in quotations cannot change city.']);
                }
                foreach ($removedRooms as $removed) {
                    if (collect($usage)->contains(fn (array $line): bool => ! empty($line['room_list'])
                        ? in_array($removed, array_column($line['room_list'], 'category'), true)
                        : str_contains((string) ($line['rooms'] ?? ''), $removed))) {
                        throw ValidationException::withMessages(['room_categories' => 'This room category is used in a quotation and cannot be removed.']);
                    }
                }
                $hotel->setRawAttributes($locked->getAttributes(), sync: true);
            } elseif (Hotel::whereRaw('LOWER(name) = ?', [mb_strtolower($vendor->name)])->exists()) {
                throw ValidationException::withMessages(['name' => 'This hotel is already in the list.']);
            } else {
                $data['name'] = $vendor->name;
                $data['country'] = $data['country'] ?? $vendor->country ?? 'Egypt';
            }
            $types = array_column($data['room_types'] ?? $hotel->room_types ?? Hotel::ROOM_TYPES, 'name');
            $periods = $data['rate_periods'] ?? $hotel->rate_periods ?? [];
            $data['rate_periods'] = collect($periods)->whereIn('room', $data['room_categories'])
                ->map(fn (array $period): array => [...$period, 'rates' => array_intersect_key($period['rates'], array_flip($types))])
                ->values()->all();
            $hotel->forceFill([...$data, 'children_policy' => ($data['children_policy'] ?? null) ?: 'Not set yet'])->save();
        });

        return $creating ? to_route('hotels.show', $hotel) : back();
    }

    /** @return LazyCollection<int, array<string, mixed>> */
    private function usage(Hotel $hotel): LazyCollection
    {
        $name = mb_strtolower($hotel->name);

        return Trip::withTrashed()->whereNotNull('program')->select(['id', 'program'])->lazyById()
            ->flatMap(fn (Trip $trip) => collect($trip->program)->filter(fn (array $line): bool => ($line['kind'] ?? '') === 'hotel' && mb_strtolower($line['name'] ?? '') === $name))
            ->values();
    }

    public function destroy(Hotel $hotel): RedirectResponse
    {
        Gate::authorize('hotels.delete');
        DB::transaction(function () use ($hotel): void {
            $hotel = Hotel::lockForUpdate()->findOrFail($hotel->id);
            if ($this->usage($hotel)->isNotEmpty()) {
                throw ValidationException::withMessages(['hotel' => 'This hotel is used in quotation lines and cannot be deleted.']);
            }
            $hotel->delete();
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Hotel removed from the catalog. It stays in Vendors.']);

        return to_route('hotels.index');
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
