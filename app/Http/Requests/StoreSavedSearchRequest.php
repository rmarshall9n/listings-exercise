<?php

namespace App\Http\Requests;

use App\Enums\PropertyType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;

class StoreSavedSearchRequest extends FormRequest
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
        return [
            'property_type' => ['nullable', new Enum(PropertyType::class)],
            'region' => ['nullable', 'string', 'max:100'],
            'min_bedrooms' => ['nullable', 'integer', 'min:0', 'max:20'],
            'max_price' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
        ];
    }

    /**
     * @return array<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (
                    ! $this->filled('property_type')
                    && ! $this->filled('region')
                    && ! $this->filled('min_bedrooms')
                    && ! $this->filled('max_price')
                ) {
                    $validator->errors()->add('criteria', 'Add at least one search criterion.');
                }
            },
        ];
    }
}
