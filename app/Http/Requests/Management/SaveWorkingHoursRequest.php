<?php

namespace App\Http\Requests\Management;

use Illuminate\Foundation\Http\FormRequest;

class SaveWorkingHoursRequest extends FormRequest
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
        if ($this->has('exceptions')) {
            return [
                'windows' => ['prohibited'],
                'exceptions' => ['present', 'array', 'list', 'max:120'],
                'exceptions.*' => ['array:date,kind,staff_id,starts_at,ends_at'],
                'exceptions.*.date' => ['required', 'date_format:Y-m-d'],
                'exceptions.*.kind' => ['required', 'in:closed,special,leave'],
                'exceptions.*.staff_id' => ['required_if:exceptions.*.kind,leave', 'nullable', 'integer'],
                'exceptions.*.starts_at' => ['required_if:exceptions.*.kind,special', 'nullable', 'date_format:H:i'],
                'exceptions.*.ends_at' => ['required_if:exceptions.*.kind,special', 'nullable', 'date_format:H:i', 'after:exceptions.*.starts_at'],
            ];
        }

        return [
            'windows' => ['required', 'array', 'max:28'],
            'windows.*.weekday' => ['required', 'integer', 'between:0,6'],
            'windows.*.starts_at' => ['required', 'date_format:H:i'],
            'windows.*.ends_at' => [
                'required',
                'date_format:H:i',
                'different:windows.*.starts_at',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'windows.required' => __('validation.windows_required'),
            'windows.*.weekday.between' => __('validation.weekday_invalid'),
            'windows.*.starts_at.date_format' => __('validation.working_hour_starts_format'),
            'windows.*.ends_at.date_format' => __('validation.working_hour_ends_format'),
            'windows.*.ends_at.different' => __('validation.working_hour_ends_different'),
        ];
    }
}
