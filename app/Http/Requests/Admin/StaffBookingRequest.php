<?php

namespace App\Http\Requests\Admin;

use App\Enums\PaymentMethod;
use App\Rules\PhMobileNumber;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * A booking the owner enters for a walk-in or a regular who booked by phone or Messenger.
 */
class StaffBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the "admin" middleware already guards these routes
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'paid' => $this->boolean('paid'),
            'customer_mobile' => PhoneNumber::normalize($this->input('customer_mobile')) ?? $this->input('customer_mobile'),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'court_id' => ['required', 'integer', 'exists:courts,id'],
            'date' => ['required', 'date_format:Y-m-d'],
            'hour' => ['required', 'integer', 'between:0,23'],
            'hours' => ['required', 'integer', 'min:1'],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'paid' => ['boolean'],
            'customer_mobile' => ['required', 'string', new PhMobileNumber],
            'customer_first_name' => ['nullable', 'string', 'max:100'],
            'customer_last_name' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function startsAt(): Carbon
    {
        return Carbon::createFromFormat('!Y-m-d', $this->input('date'))->setTime($this->integer('hour'), 0);
    }
}
