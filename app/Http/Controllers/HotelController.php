<?php

namespace App\Http\Controllers;

use App\Models\Hotel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class HotelController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless(in_array($request->user()->workflowRole(), ['rep', 'manager', 'reservation', 'accounting', 'gm', 'ceo'], true), 403);

        return Inertia::render('Hotels', ['hotels' => Hotel::orderBy('id')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('editHotels');
        $hotel = $request->filled('id') ? Hotel::findOrFail($request->integer('id')) : new Hotel;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('hotels')->ignore($hotel)],
            'city' => 'required|string|max:100', 'country' => 'required|string|max:100', 'category' => 'required|string|max:100',
            'room_categories' => 'required|array|min:1|max:50', 'room_categories.*' => 'required|string|max:100|distinct',
            'children_policy' => 'nullable|string|max:2000', 'supplements' => 'present|array|max:50',
            'supplements.*' => 'array:name,year', 'supplements.*.name' => 'required|string|max:255', 'supplements.*.year' => 'required|integer|min:2000|max:2200',
        ]);
        $hotel->forceFill($data)->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Hotel catalog updated.']);

        return back();
    }

    public function category(Request $request, Hotel $hotel): RedirectResponse
    {
        Gate::authorize('editHotels');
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
