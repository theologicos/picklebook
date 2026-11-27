<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

class RescheduleBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the "admin" middleware already guards these routes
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
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function startsAt(): Carbon
    {
        return Carbon::createFromFormat('!Y-m-d', $this->input('date'))->setTime($this->integer('hour'), 0);
    }
}
