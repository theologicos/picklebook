<?php

namespace App\Http\Requests\Admin;

use App\Rules\PhMobileNumber;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

class SettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the "admin" middleware already guards these routes
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            // An unticked checkbox sends nothing, so turn it into false.
            'allow_pay_at_court' => $this->boolean('allow_pay_at_court'),
            'peak_hours' => array_values(array_map('intval', (array) $this->input('peak_hours', []))),
            'gcash_number' => PhoneNumber::normalize($this->input('gcash_number')) ?? $this->input('gcash_number'),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'business_name' => ['required', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'contact_number' => ['nullable', 'string', 'max:30'],
            'open_hour' => ['required', 'integer', 'between:0,23'],
            'close_hour' => ['required', 'integer', 'between:1,24', 'gt:open_hour'],
            'peak_hours' => ['array'],
            'peak_hours.*' => ['integer', 'between:0,23', 'distinct'],
            'max_duration_hours' => ['required', 'integer', 'between:1,12'],
            'advance_booking_days' => ['required', 'integer', 'between:0,90'],
            'payment_hold_minutes' => ['required', 'integer', 'between:5,1440'],
            'cancellation_hours_before' => ['required', 'integer', 'between:0,168'],
            'allow_pay_at_court' => ['boolean'],
            'gcash_number' => ['nullable', 'string', new PhMobileNumber],
            'gcash_account_name' => ['nullable', 'string', 'max:100', 'required_with:gcash_number'],
            'messenger_page' => ['nullable', 'string', 'max:255'],
            'default_locale' => ['required', 'in:en,fil'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'business_name' => __('business name'),
            'open_hour' => __('opening time'),
            'close_hour' => __('closing time'),
            'peak_hours' => __('peak hours'),
            'max_duration_hours' => __('longest booking'),
            'advance_booking_days' => __('days ahead'),
            'payment_hold_minutes' => __('payment hold'),
            'cancellation_hours_before' => __('cancellation cut-off'),
            'gcash_number' => __('GCash number'),
            'gcash_account_name' => __('GCash account name'),
            'messenger_page' => __('Facebook page'),
            'default_locale' => __('language'),
        ];
    }
}
