<?php

namespace App\Http\Requests\Tenants;

use App\Rules\TenantName;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SaveTenantRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', new TenantName],
            'tax_rate' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:99.99'],
            'ml_classic_fee_rate' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:99.99'],
            'ml_premium_fee_rate' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:99.99'],
            'ml_free_shipping_threshold' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'ml_fixed_fee_below_threshold' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'ml_free_shipping_cost' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'default_packaging_cost' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'default_target_margin' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:99.99'],
        ];
    }
}
