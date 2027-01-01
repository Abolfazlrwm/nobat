<?php

namespace App\Http\Requests\Management;

use App\Models\Business;
use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;

class UpdateBusinessProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Owners type the phone however they like (Persian digits, spaces,
     * +98); it is validated and stored in the canonical local form. Input
     * without a single digit is left as typed, so the rule can name it.
     */
    public function prepareForValidation(): void
    {
        $phone = $this->input('phone');

        if (is_string($phone) && Phone::normalize($phone) !== '') {
            $this->merge(['phone' => Phone::normalize($phone)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return Business::detailRules() + [
            'brand_color' => ['sometimes', 'required', 'string', 'in:teal,indigo,berry,forest'],
            'logo_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'cover_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }
}
