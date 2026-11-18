<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Models\Tenant;
use App\Rules\ValidGtin;
use App\Services\Gtin;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        $product = $this->route('product');

        return $product instanceof Product
            ? $this->user()->can('update', $product)
            : $this->user()->can('create', [Product::class, $this->route('current_tenant')]);
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        /** @var Tenant $tenant */
        $tenant = $this->route('current_tenant');

        return [
            'sku' => ['required', 'string', 'max:100', Rule::unique('products')->where('tenant_id', $tenant->id)->ignore($this->route('product')), Rule::unique('product_variants', 'sku')->where(fn ($query) => $query->where('tenant_id', $tenant->id)->when($this->route('product'), fn ($query, $product) => $query->where('product_id', '!=', $product->id)))],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'barcode' => ['nullable', 'string', new ValidGtin],
            'catalog_category_id' => ['nullable', 'integer', Rule::exists('catalog_categories', 'id')],
            'brand' => ['nullable', 'string', 'max:100'],
            'price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'cost_price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'shipping_cost' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'packaging_cost' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'sku.required' => 'Informe o SKU do produto.',
            'sku.unique' => 'Este SKU já está em uso neste tenant, inclusive em produtos arquivados.',
            'name.required' => 'Informe o nome do produto.',
            'price.required' => 'Informe o preço de venda.',
            'price.decimal' => 'Use no máximo duas casas decimais no preço.',
            'price.min' => 'O preço não pode ser negativo.',
            'cost_price.decimal' => 'Use no máximo duas casas decimais no preço de custo.',
            'cost_price.min' => 'O preço de custo não pode ser negativo.',
            'shipping_cost.decimal' => 'Use no máximo duas casas decimais no custo de frete.',
            'shipping_cost.min' => 'O custo de frete não pode ser negativo.',
            'packaging_cost.decimal' => 'Use no máximo duas casas decimais no custo de embalagem.',
            'packaging_cost.min' => 'O custo de embalagem não pode ser negativo.',
        ];
    }

    /** @return array<string, mixed> */
    public function productAttributes(): array
    {
        $data = $this->validated();
        $product = $this->route('product');
        $barcode = array_key_exists('barcode', $data)
            ? $data['barcode']
            : ($product instanceof Product ? $product->barcode : null);

        return [...$data, 'barcode_is_internal' => is_string($barcode) && (new Gtin)->isInternal($barcode)];
    }
}
