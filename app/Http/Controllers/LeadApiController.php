<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreApiLeadRequest;
use App\Http\Resources\ApiLeadResource;
use App\Models\Trip;
use Illuminate\Http\JsonResponse;

class LeadApiController extends Controller
{
    public function store(StoreApiLeadRequest $request): JsonResponse
    {
        $data = $request->validated();
        $website = $data['website'] ?? null;
        $trip = new Trip;
        $trip->forceFill([
            'name' => $data['full_name'] ?? 'Unnamed lead', 'email' => $data['email'] ?? '', 'phone' => $data['phone'] ?? '', 'website' => $website,
            'language' => $data['language'] ?? 'English', 'country' => $data['country'] ?? null, 'source' => $data['campaign_source'] ?? 'Organic Leads',
            'interest' => $data['subject'] ?? null, 'destination' => $data['destinations'] ?? '', 'arrival' => $data['from_date'] ?? null, 'departure' => $data['to_date'] ?? null,
            'requested_duration' => $data['duration'] ?? null, 'adults' => $data['adults'] ?? 1, 'children' => $data['children'] ?? 0, 'budget_label' => $data['budget'] ?? null,
            'budget_cents' => $this->cents($data['budget_amount'] ?? 0), 'price_cents' => $this->cents($data['value'] ?? 0),
            'notes' => $data['comments'] ?? null, 'source_created_at' => $data['created_at'] ?? null,
            'stage' => 'new', 'owner_id' => null, 'assigned_at' => null,
            'history' => [['at' => now()->toIso8601String(), 'by' => 'Lead API', 'message' => $website ? 'Lead received from '.$website.'. Waiting for assignment.' : 'Lead received. Waiting for assignment.']],
        ]);
        if (isset($data['hotel_level'])) {
            $trip->hotel_level = $data['hotel_level'];
        }
        $trip->save();

        return (new ApiLeadResource($trip->refresh()))->additional(['message' => 'Lead created successfully.'])->response()->setStatusCode(201);
    }

    private function cents(int|float|string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', (string) $amount, 2), 2, '');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }
}
