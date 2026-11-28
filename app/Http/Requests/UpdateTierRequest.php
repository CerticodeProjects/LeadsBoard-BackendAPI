<?php

namespace App\Http\Requests;

use App\Models\Tier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTierRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $tier = $this->route('tier');
        $tierId = $tier instanceof Tier ? $tier->id : $tier;

        return [
            'slug' => [
                'sometimes',
                'string',
                'max:32',
                'regex:/^[a-z][a-z0-9_-]*$/',
                Rule::unique('tiers', 'slug')->ignore($tierId),
            ],
            'name' => ['sometimes', 'string', 'max:100'],
            'rate_limit_per_minute' => ['sometimes', 'integer', 'min:0'],
            'daily_request_limit' => ['sometimes', 'integer', 'min:0'],
            'max_keys' => ['sometimes', 'integer', 'min:1'],
            'can_export' => ['sometimes', 'boolean'],
            'can_bulk_operations' => ['sometimes', 'boolean'],
            'scopes' => ['sometimes', 'array'],
            'scopes.*' => ['string', 'exists:api_scopes,name'],
            'field_restrictions' => ['sometimes', 'array'],
            'field_restrictions.*.resource' => ['required_with:field_restrictions', 'string', 'max:30'],
            'field_restrictions.*.field_name' => ['required_with:field_restrictions', 'string', 'max:50'],
            'field_restrictions.*.restriction_type' => ['sometimes', 'string', 'max:30'],
        ];
    }
}

