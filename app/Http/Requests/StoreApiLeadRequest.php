<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreApiLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => strtolower(trim($this->input('email')))]);
        }
    }

    public function rules(): array
    {
        $money = ['nullable', 'numeric', 'min:0', 'max:1000000000', 'regex:/^\d+(\.\d{1,2})?$/'];

        return [
            'full_name' => 'nullable|string|max:255', 'email' => 'nullable|email|max:255', 'phone' => 'nullable|string|max:50',
            'website' => 'nullable|string|max:255', 'language' => ['nullable', Rule::in(['English', 'Spanish', 'Italian', 'French'])],
            'country' => 'nullable|string|max:100', 'campaign_source' => 'nullable|string|max:255', 'subject' => 'nullable|string|max:255',
            'destinations' => 'nullable|string|max:255', 'from_date' => 'nullable|date_format:Y-m-d', 'to_date' => 'nullable|date_format:Y-m-d',
            'duration' => 'nullable|integer|min:2|max:3661', 'adults' => 'nullable|integer|min:1|max:1000', 'children' => 'nullable|integer|min:0|max:1000',
            'budget' => 'nullable|string|max:100', 'budget_amount' => $money, 'value' => $money, 'comments' => 'nullable|string|max:10000',
            'created_at' => 'nullable|date_format:Y-m-d H:i:s|after_or_equal:1900-01-01 00:00:00|before_or_equal:now',
            'hotel_level' => ['nullable', Rule::in(['5 Stars Luxury', '4 Stars Superior', 'Boutique / Nile Cruise'])],
            'owner_id' => 'prohibited', 'stage' => 'prohibited', 'assigned_at' => 'prohibited', 'price_cents' => 'prohibited', 'payments' => 'prohibited',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $this->filled(['from_date', 'to_date']) || $validator->errors()->hasAny(['from_date', 'to_date'])) {
                return;
            }
            if ($this->input('to_date') <= $this->input('from_date')) {
                $validator->errors()->add('to_date', 'The departure date must be after the arrival date.');

                return;
            }
            $days = (int) Carbon::parse($this->input('from_date'))->diffInDays(Carbon::parse($this->input('to_date'))) + 1;
            if ($days > 3661) {
                $validator->errors()->add('to_date', 'Trip length cannot exceed 3661 days.');
            }
            if ($this->filled('duration') && ! $validator->errors()->has('duration') && (int) $this->input('duration') !== $days) {
                $validator->errors()->add('duration', "Duration must match the dates: {$days} days, including arrival and departure.");
            }
        }];
    }
}
