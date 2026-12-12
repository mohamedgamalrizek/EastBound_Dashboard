<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

class ApiLeadResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $nights = (int) Carbon::parse($this->arrival)->diffInDays(Carbon::parse($this->departure));

        return [
            'id' => $this->id, 'reference' => 'L-'.$this->id, 'stage' => $this->stage,
            'assignment_status' => $this->owner_id ? 'assigned' : 'waiting_for_assignment',
            'duration' => $nights + 1, 'nights' => $nights,
            'received_at' => $this->created_at->toIso8601String(), 'source_created_at' => $this->source_created_at,
        ];
    }
}
