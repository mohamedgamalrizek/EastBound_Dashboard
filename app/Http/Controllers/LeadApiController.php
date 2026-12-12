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
        $trip = new Trip;
        $trip->forceFill([
            'name' => $data['full_name'], 'email' => $data['email'], 'phone' => $data['phone'], 'website' => $data['website'],
            'language' => $data['language'], 'country' => $data['country'] ?? null, 'source' => $data['campaign_source'] ?? 'Organic Leads',
            'interest' => $data['subject'] ?? null, 'destination' => $data['destinations'], 'arrival' => $data['from_date'], 'departure' => $data['to_date'],
            'adults' => $data['adults'], 'children' => $data['children'] ?? 0, 'budget_label' => $data['budget'] ?? null,
            'budget_cents' => $this->cents($data['budget_amount'] ?? 0), 'price_cents' => $this->cents($data['value'] ?? 0),
            'notes' => $data['comments'] ?? null, 'source_created_at' => $data['created_at'] ?? null,
            'stage' => 'new', 'owner_id' => null, 'assigned_at' => null,
            'history' => [['at' => now()->toIso8601String(), 'by' => 'Lead API', 'message' => 'Lead received from '.$data['website'].'. Waiting for assignment.']],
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
