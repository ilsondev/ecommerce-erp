<?php

namespace App\Http\Requests;

use App\Rules\ValidGtin;
use Illuminate\Foundation\Http\FormRequest;

class SaveProductVariantsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('product'));
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'variants' => ['required', 'array', 'min:1', 'max:200'],
            'variants.*' => ['required', 'array:id,sku,color,size,barcode,price,is_active,color_value_id,size_value_id'],
            'variants.*.id' => ['nullable', 'integer', 'distinct'],
            'variants.*.sku' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'variants.*.color' => ['nullable', 'string', 'max:60'],
            'variants.*.size' => ['nullable', 'string', 'max:30'],
            'variants.*.color_value_id' => ['nullable', 'required_with:variants.*.color', 'integer'],
            'variants.*.size_value_id' => ['nullable', 'required_with:variants.*.size', 'integer'],
            'variants.*.barcode' => ['nullable', 'string', new ValidGtin],
            'variants.*.price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'variants.*.is_active' => ['required', 'boolean'],
            'stock_destination_index' => ['nullable', 'integer', 'min:0', 'max:199'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'variants.required' => 'Adicione pelo menos uma combinação à grade.',
            'variants.*.color_value_id.required_with' => 'Selecione a cor padronizada do sistema.',
            'variants.*.size_value_id.required_with' => 'Selecione o tamanho padronizado do sistema.',
            'variants.max' => 'A grade pode ter até 200 combinações.',
            'variants.*.sku.required' => 'Informe o SKU desta variação.',
            'variants.*.sku.distinct' => 'Cada variação precisa de um SKU diferente.',
            'variants.*.price.min' => 'O preço não pode ser negativo.',
            'variants.*.price.decimal' => 'Use no máximo duas casas decimais no preço.',
        ];
    }
}
