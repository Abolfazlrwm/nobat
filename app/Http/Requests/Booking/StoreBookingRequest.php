<?php

namespace App\Http\Requests\Booking;

use App\Models\Business;
use App\Services\Booking\BookingClock;
use Illuminate\Foundation\Http\FormRequest;

class StoreBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Business $business */
        $business = $this->route('business');
        $clock = $business->booking_timezone;

        return [
            // Resolve both IDs only through the route business in the controller.
            'service_id' => ['required', 'integer'],
            'staff_id' => ['nullable', 'integer'],
            // Preserve the legacy UTC input contract. Local schedules accept
            // exactly the wall label emitted by the slot endpoint, no offset.
            'starts_at' => $clock === BookingClock::Utc
                ? ['required', 'date', 'after:now']
                : ['required', 'date_format:Y-m-d\TH:i:s', 'after:'.$clock->local(now())->format('Y-m-d\TH:i:s')],
            'customer_name' => ['required', 'string', 'max:100'],
            'customer_phone' => ['required', 'string', 'regex:/^09\d{9}$/'],
            'notes' => ['nullable', 'string', 'max:500'],
            'discount_code' => ['nullable', 'string', 'max:40'],
            // Standing appointment: total occurrences, 1 = a one-off booking.
            'repeat_weeks' => ['nullable', 'integer', 'min:1', 'max:8'],
        ];
    }

    public function messages(): array
    {
        return [
            'service_id.required' => __('validation.booking_service_required'),
            'starts_at.required' => __('validation.booking_slot_required'),
            'starts_at.date' => __('validation.booking_slot_date'),
            'starts_at.date_format' => __('validation.booking_slot_date'),
            'starts_at.after' => __('validation.booking_slot_future'),
            'customer_name.required' => __('validation.booking_name_required'),
            'customer_name.max' => __('validation.booking_name_max'),
            'customer_phone.required' => __('validation.booking_phone_required'),
            'customer_phone.regex' => __('validation.booking_phone_regex'),
            'notes.max' => __('validation.booking_notes_max'),
            'repeat_weeks.max' => __('validation.booking_repeat_max'),
        ];
    }
}
