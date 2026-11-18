<?php

use App\Models\CatalogAttribute;
use App\Models\CatalogCategory;
use App\Models\CatalogValue;
use App\Models\MarketplaceAttribute;
use App\Models\MarketplaceAttributeValue;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceReferenceSet;
use App\Services\Marketplaces\ImportMarketplaceCategory;
use App\Services\Marketplaces\MarketplaceDomainSnapshot;
use Database\Seeders\MercadoLivreDomainSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

function officialDomainFixture(): void
{
    $root = ['id' => 'MLB100', 'name' => 'Roupas'];
    $leaf = ['id' => 'MLB101', 'name' => 'Leggings'];
    $importer = app(ImportMarketplaceCategory::class);
    $importer->handle('mercado_livre', [...$root, 'children_categories' => [$leaf], 'path_from_root' => [$root]], []);
    $importer->handle('mercado_livre', [...$leaf, 'children_categories' => [], 'path_from_root' => [$root, $leaf], 'settings' => ['catalog_domain' => 'MLB-PANTS']], [[
        'id' => 'COLOR', 'name' => 'Cor', 'hint' => 'Escolha a cor predominante', 'value_type' => 'list', 'hierarchy' => 'CHILD_PK',
        'relevance' => 1, 'value_max_length' => 60, 'tags' => ['required' => true], 'attribute_group_id' => 'MAIN', 'attribute_group_name' => 'Características principais',
        'allowed_units' => [], 'values' => [['id' => '52005', 'name' => 'Marrom', 'metadata' => ['rgb' => 'A0522D']], ['id' => '52049', 'name' => 'Preto']],
    ]]);
    MarketplaceCategory::query()->where('external_id', 'MLB101')->update(['technical_specs' => ['input' => ['groups' => []], 'output' => ['groups' => []]]]);
    foreach (MarketplaceDomainSnapshot::ReferenceCodes as $code) {
        MarketplaceReferenceSet::query()->create(['marketplace' => 'mercado_livre', 'code' => $code, 'name' => $code, 'payload' => $code === 'category_roots' ? [$root] : [['id' => 'example', 'name' => 'Referência de teste']], 'synced_at' => now()]);
    }
}

function clearOfficialDomainFixture(): void
{
    MarketplaceAttributeValue::query()->delete();
    MarketplaceAttribute::query()->delete();
    MarketplaceCategory::query()->delete();
    CatalogValue::query()->delete();
    CatalogCategory::query()->orderByDesc('id')->get()->each->delete();
    CatalogAttribute::query()->delete();
    MarketplaceReferenceSet::query()->delete();
}

test('complete metadata preserves names field codes descriptions units and raw values', function () {
    officialDomainFixture();

    $this->assertDatabaseHas('catalog_attributes', ['code' => 'color', 'name' => 'Cor', 'description' => 'Escolha a cor predominante', 'data_type' => 'list']);
    $this->assertDatabaseHas('marketplace_attributes', ['external_id' => 'COLOR', 'name' => 'Cor', 'description' => 'Escolha a cor predominante', 'hierarchy' => 'CHILD_PK', 'value_max_length' => 60, 'attribute_group_name' => 'Características principais']);
    expect(MarketplaceAttribute::query()->sole()->raw_payload['tags'])->toBe(['required' => true]);
    expect(MarketplaceAttributeValue::query()->where('external_id', '52005')->sole()->raw_payload['metadata'])->toBe(['rgb' => 'A0522D']);
});

test('an offline seeder recreates the official domains idempotently without API credentials', function () {
    Storage::fake('local');
    Http::preventStrayRequests();
    officialDomainFixture();
    $directory = Storage::disk('local')->path('domains');
    $manifest = app(MarketplaceDomainSnapshot::class)->export($directory);
    clearOfficialDomainFixture();
    config(['marketplaces.domain_snapshot_path' => $directory]);

    $this->seed(MercadoLivreDomainSeeder::class);
    $this->seed(MercadoLivreDomainSeeder::class);

    expect($manifest['complete'])->toBeTrue();
    expect($manifest['records'])->toBe(7);
    $this->assertDatabaseCount('catalog_attributes', 1);
    $this->assertDatabaseCount('catalog_values', 2);
    $this->assertDatabaseCount('marketplace_categories', 2);
    $this->assertDatabaseCount('marketplace_attribute_values', 2);
    $this->assertDatabaseCount('marketplace_reference_sets', 5);
    $this->assertDatabaseHas('marketplace_attributes', ['external_id' => 'COLOR', 'description' => 'Escolha a cor predominante']);
    expect(MarketplaceCategory::query()->where('external_id', 'MLB101')->sole()->technical_specs)->toBe(['input' => ['groups' => []], 'output' => ['groups' => []]]);
    Http::assertNothingSent();
});

test('a corrupted snapshot is rejected before inserting any records', function () {
    Storage::fake('local');
    officialDomainFixture();
    $directory = Storage::disk('local')->path('domains');
    $snapshot = app(MarketplaceDomainSnapshot::class);
    $snapshot->export($directory);
    clearOfficialDomainFixture();
    File::append($directory.'/catalog.ndjson.gz', 'corruption');

    expect(fn () => $snapshot->restore($directory))->toThrow(RuntimeException::class);

    $this->assertDatabaseCount('marketplace_categories', 0);
    $this->assertDatabaseCount('marketplace_reference_sets', 0);
});

test('an incomplete import cannot be exported or restored as a complete seed', function () {
    Storage::fake('local');
    officialDomainFixture();
    MarketplaceCategory::query()->where('external_id', 'MLB101')->update(['technical_specs' => null]);
    $directory = Storage::disk('local')->path('domains');
    $snapshot = app(MarketplaceDomainSnapshot::class);

    expect(fn () => $snapshot->export($directory))->toThrow(RuntimeException::class);
    $manifest = $snapshot->export($directory, true);

    expect($manifest['complete'])->toBeFalse();
    expect(fn () => $snapshot->restore($directory))->toThrow(RuntimeException::class);
});

test('equal size names from different product domains remain distinct system references', function () {
    $importer = app(ImportMarketplaceCategory::class);
    $attributes = [['id' => 'SIZE', 'name' => 'Tamanho', 'value_type' => 'list', 'values' => [['id' => '36', 'name' => '36']]]];
    $importer->handle('mercado_livre', ['id' => 'MLB101', 'name' => 'Calças', 'children_categories' => [], 'settings' => ['catalog_domain' => 'MLB-PANTS']], $attributes);
    $importer->handle('mercado_livre', ['id' => 'MLB102', 'name' => 'Tênis', 'children_categories' => [], 'settings' => ['catalog_domain' => 'MLB-SNEAKERS']], $attributes);

    $this->assertDatabaseCount('catalog_values', 2);
    $this->assertDatabaseHas('catalog_values', ['attribute' => 'size', 'name' => '36', 'scope' => 'MLB-PANTS']);
    $this->assertDatabaseHas('catalog_values', ['attribute' => 'size', 'name' => '36', 'scope' => 'MLB-SNEAKERS']);
});
