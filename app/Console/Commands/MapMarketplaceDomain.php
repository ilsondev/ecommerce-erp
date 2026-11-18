<?php

namespace App\Console\Commands;

use App\Models\CatalogValue;
use App\Models\MarketplaceAttribute;
use App\Models\MarketplaceAttributeValue;
use App\Models\MarketplaceCategory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class MapMarketplaceDomain extends Command
{
    protected $signature = 'marketplaces:map-domain {marketplace} {category : External category ID} {catalog_category_id : System category ID} {--attribute= : System attribute code, for example color} {--external-attribute= : External attribute code} {--value= : System domain value ID} {--external-value= : External value ID}';

    protected $description = 'Maintain global category and attribute mappings without asking each tenant';

    public function handle(): int
    {
        $data = [
            'category' => $this->argument('catalog_category_id'), 'attribute' => $this->option('attribute'),
            'external_attribute' => $this->option('external-attribute'), 'value' => $this->option('value'),
            'external_value' => $this->option('external-value'),
        ];
        $validator = Validator::make($data, [
            'category' => ['required', 'integer', 'exists:catalog_categories,id'],
            'attribute' => ['nullable', 'required_with:external_attribute,value,external_value', 'string', 'max:100'],
            'external_attribute' => ['nullable', 'required_with:attribute,value,external_value', 'string', 'max:100'],
            'value' => ['nullable', 'required_with:attribute,external_attribute,external_value', 'integer', 'exists:catalog_values,id'],
            'external_value' => ['nullable', 'required_with:attribute,external_attribute,value', 'string', 'max:100'],
        ]);
        if ($validator->fails()) {
            $this->components->error($validator->errors()->first());

            return self::FAILURE;
        }
        $category = MarketplaceCategory::query()->where('marketplace', $this->argument('marketplace'))->where('external_id', $this->argument('category'))->first();
        $attribute = null;
        $externalValue = null;
        if ($data['attribute'] !== null && $category) {
            $attribute = MarketplaceAttribute::query()->where('marketplace_category_id', $category->id)->where('external_id', $data['external_attribute'])->where('is_active', true)->first();
            $externalValue = $attribute ? MarketplaceAttributeValue::query()->where('marketplace_attribute_id', $attribute->id)->where('external_id', $data['external_value'])->where('is_active', true)->first() : null;
        }
        if (! $category || ($data['attribute'] !== null && (! $attribute || ! $externalValue || ! CatalogValue::query()->whereKey($data['value'])->where('attribute', $data['attribute'])->exists()))) {
            $this->components->error('Categoria, atributo ou valor incompatível. Importe os dados oficiais antes de criar o vínculo.');

            return self::FAILURE;
        }
        DB::transaction(function () use ($category, $attribute, $externalValue, $data): void {
            $category->update(['catalog_category_id' => $data['category']]);
            if ($attribute && $externalValue) {
                $attribute->update(['catalog_attribute' => $data['attribute']]);
                $externalValue->update(['catalog_value_id' => $data['value']]);
            }
        });
        $this->components->info('Vínculo global atualizado para todos os tenants.');

        return self::SUCCESS;
    }
}
