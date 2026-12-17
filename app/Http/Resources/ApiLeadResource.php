<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

class ApiLeadResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $duration = $this->arrival && $this->departure
            ? (int) Carbon::parse($this->arrival)->diffInDays(Carbon::parse($this->departure)) + 1
            : $this->requested_duration;

        return [
            'id' => $this->id, 'reference' => 'L-'.$this->id, 'stage' => $this->stage,
            'assignment_status' => $this->owner_id ? 'assigned' : 'waiting_for_assignment',
            'duration' => $duration, 'nights' => $duration === null ? null : max(0, $duration - 1),
            'received_at' => $this->created_at->toIso8601String(), 'source_created_at' => $this->source_created_at,
        ];
    }
}
