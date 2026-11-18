<?php

use App\Jobs\SyncMarketplaceCategory;
use App\Jobs\SyncMarketplaceReferences;
use App\Jobs\SyncMarketplaceTechnicalSpecs;
use App\Models\CatalogCategory;
use App\Models\CatalogValue;
use App\Models\MarketplaceAttribute;
use App\Models\MarketplaceAttributeValue;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceConnection;
use App\Models\User;
use App\Services\Marketplaces\MarketplaceValueResolver;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    config(['marketplaces.reference_connection_id' => null]);
    Http::preventStrayRequests();
    Queue::fake([SyncMarketplaceTechnicalSpecs::class, SyncMarketplaceReferences::class]);
});

function authorizedTaxonomyAccount(): void
{
    $connection = MarketplaceConnection::factory()->create();
    config(['marketplaces.reference_connection_id' => $connection->id]);
}

function fitnessTaxonomyFixture(array $colors = [['id' => '52049', 'name' => 'Preto']], ?array $nextColors = null): void
{
    authorizedTaxonomyAccount();
    $attributes = fn (array $options) => [
        ['id' => 'COLOR', 'name' => 'Cor', 'value_type' => 'list', 'tags' => ['allow_variations' => true], 'values' => $options],
        ['id' => 'SIZE', 'name' => 'Tamanho', 'value_type' => 'list', 'tags' => ['required' => true], 'values' => [['id' => 'size-m', 'name' => 'M']]],
    ];
    Http::fake([
        'https://api.mercadolibre.com/categories/MLB101' => Http::response([
            'id' => 'MLB101', 'name' => 'Leggings', 'children_categories' => [],
            'path_from_root' => [['id' => 'MLB100', 'name' => 'Roupas'], ['id' => 'MLB101', 'name' => 'Leggings']],
            'settings' => ['max_pictures_per_item' => 12],
        ]),
        'https://api.mercadolibre.com/categories/MLB101/attributes' => Http::sequence()->push($attributes($colors))->push($attributes($nextColors ?? $colors)),
    ]);
}

test('official category attributes and values are imported idempotently with system domain mappings', function () {
    fitnessTaxonomyFixture();

    (new SyncMarketplaceCategory('mercado_livre', 'MLB101'))->handle();
    (new SyncMarketplaceCategory('mercado_livre', 'MLB101'))->handle();

    $this->assertDatabaseCount('catalog_categories', 1);
    $this->assertDatabaseCount('catalog_values', 2);
    $this->assertDatabaseCount('marketplace_attribute_values', 2);
    $this->assertDatabaseHas('marketplace_categories', ['external_id' => 'MLB101', 'is_leaf' => true, 'sync_status' => 'ready']);
    $this->assertDatabaseHas('marketplace_attributes', ['external_id' => 'SIZE', 'is_active' => true]);
    $color = CatalogValue::query()->where('attribute', 'color')->sole();
    $this->assertDatabaseHas('marketplace_attribute_values', ['external_id' => '52049', 'catalog_value_id' => $color->id]);
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer test-token'));
});

test('refresh preserves curated mappings and deactivates removed external options', function () {
    fitnessTaxonomyFixture([['id' => '52049', 'name' => 'Preto'], ['id' => '52028', 'name' => 'Azul']], [['id' => '52049', 'name' => 'Preto']]);
    (new SyncMarketplaceCategory('mercado_livre', 'MLB101'))->handle();
    $canonical = CatalogValue::factory()->create(['name' => 'Preto padronizado']);
    MarketplaceAttributeValue::query()->where('external_id', '52049')->update(['catalog_value_id' => $canonical->id]);

    (new SyncMarketplaceCategory('mercado_livre', 'MLB101'))->handle();

    $this->assertDatabaseHas('marketplace_attribute_values', ['external_id' => '52049', 'catalog_value_id' => $canonical->id, 'is_active' => true]);
    $this->assertDatabaseHas('marketplace_attribute_values', ['external_id' => '52028', 'is_active' => false]);
});

test('a malformed response does not replace previously imported taxonomy', function () {
    fitnessTaxonomyFixture([['id' => '52049', 'name' => 'Preto']], [['id' => 'bad']]);
    (new SyncMarketplaceCategory('mercado_livre', 'MLB101'))->handle();

    expect(fn () => (new SyncMarketplaceCategory('mercado_livre', 'MLB101'))->handle())->toThrow(UnexpectedValueException::class);

    $this->assertDatabaseHas('marketplace_attribute_values', ['external_id' => '52049', 'is_active' => true]);
    $this->assertDatabaseCount('catalog_values', 2);
});

test('category trees are imported as small recursive queued jobs', function () {
    authorizedTaxonomyAccount();
    Queue::fake([SyncMarketplaceCategory::class, SyncMarketplaceTechnicalSpecs::class, SyncMarketplaceReferences::class]);
    Http::fake(['https://api.mercadolibre.com/categories/MLB100' => Http::response([
        'id' => 'MLB100', 'name' => 'Roupas', 'path_from_root' => [['id' => 'MLB100', 'name' => 'Roupas']],
        'children_categories' => [['id' => 'MLB101', 'name' => 'Leggings']],
    ])]);

    (new SyncMarketplaceCategory('mercado_livre', 'MLB100', true))->handle();

    Queue::assertPushed(SyncMarketplaceCategory::class, fn ($job) => $job->externalId === 'MLB101' && $job->recursive && $job->queue === 'marketplaces');
    Http::assertSentCount(1);
    $this->assertDatabaseHas('marketplace_categories', ['external_id' => 'MLB100', 'is_leaf' => false]);
});

test('taxonomy command uses the official roots and queues the import', function () {
    authorizedTaxonomyAccount();
    Queue::fake([SyncMarketplaceCategory::class, SyncMarketplaceTechnicalSpecs::class, SyncMarketplaceReferences::class]);
    Http::fake(['https://api.mercadolibre.com/sites/MLB/categories' => Http::response([['id' => 'MLB100', 'name' => 'Roupas']])]);

    $this->artisan('marketplaces:sync-taxonomy')->assertSuccessful();

    Queue::assertPushed(SyncMarketplaceCategory::class, fn ($job) => $job->externalId === 'MLB100' && $job->recursive);
});

test('taxonomy command refuses missing credentials without enqueuing unusable imports', function () {
    config(['marketplaces.mercado_livre.access_token' => null]);
    Queue::fake([SyncMarketplaceCategory::class, SyncMarketplaceTechnicalSpecs::class, SyncMarketplaceReferences::class]);

    $this->artisan('marketplaces:sync-taxonomy')->assertFailed();

    Queue::assertNothingPushed();
    Http::assertNothingSent();
});

test('a denied API request does not enqueue incomplete data', function () {
    authorizedTaxonomyAccount();
    Queue::fake([SyncMarketplaceCategory::class, SyncMarketplaceTechnicalSpecs::class, SyncMarketplaceReferences::class]);
    Http::fake(['https://api.mercadolibre.com/sites/MLB/categories' => Http::response(['error' => 'forbidden'], 403)]);

    $this->artisan('marketplaces:sync-taxonomy')->assertFailed();

    Queue::assertNothingPushed();
    $this->assertDatabaseCount('catalog_categories', 0);
});

test('mapping resolution translates system values independently for each marketplace', function () {
    fitnessTaxonomyFixture();
    (new SyncMarketplaceCategory('mercado_livre', 'MLB101'))->handle();
    $category = CatalogCategory::query()->sole();
    $color = CatalogValue::query()->where('attribute', 'color')->sole();
    $otherCategory = MarketplaceCategory::query()->create(['marketplace' => 'future', 'external_id' => 'fitness-pants', 'catalog_category_id' => $category->id, 'name' => 'Fitness pants', 'is_leaf' => true, 'sync_status' => 'ready']);
    $otherAttribute = MarketplaceAttribute::query()->create(['marketplace_category_id' => $otherCategory->id, 'external_id' => 'color_code', 'catalog_attribute' => 'color', 'name' => 'Color', 'value_type' => 'list', 'tags' => []]);
    MarketplaceAttributeValue::query()->create(['marketplace_attribute_id' => $otherAttribute->id, 'external_id' => 'black', 'name' => 'Black', 'catalog_value_id' => $color->id]);
    $resolver = app(MarketplaceValueResolver::class);

    expect($resolver->resolve('mercado_livre', $category->id, 'COLOR', $color->id))->toBe(['category_id' => 'MLB101', 'attribute_id' => 'COLOR', 'value_id' => '52049', 'value_name' => 'Preto']);
    expect($resolver->resolve('future', $category->id, 'color', $color->id))->toBe(['category_id' => 'fitness-pants', 'attribute_id' => 'color_code', 'value_id' => 'black', 'value_name' => 'Black']);
});

test('an unmapped value is blocked rather than guessed or sent with a wrong external ID', function () {
    fitnessTaxonomyFixture();
    (new SyncMarketplaceCategory('mercado_livre', 'MLB101'))->handle();
    $category = CatalogCategory::query()->sole();
    $unknown = CatalogValue::factory()->create();

    expect(fn () => app(MarketplaceValueResolver::class)->resolve('mercado_livre', $category->id, 'COLOR', $unknown->id))->toThrow(ValidationException::class);
});

test('category search reads the shared database and never queries the marketplace during registration', function () {
    CatalogCategory::factory()->published()->create(['name' => 'Leggings']);
    CatalogCategory::factory()->published()->create(['name' => 'Tops']);
    $user = User::factory()->create();

    $this->actingAs($user)->getJson(route('catalog.categories', [$user->currentTenant, 'search' => 'Legg']))->assertOk()->assertJsonCount(1, 'categories')->assertJsonPath('categories.0.name', 'Leggings');

    Http::assertNothingSent();
});

test('global mappings are maintained once by the operator and refresh does not undo them', function () {
    fitnessTaxonomyFixture();
    (new SyncMarketplaceCategory('mercado_livre', 'MLB101'))->handle();
    $category = CatalogCategory::factory()->create(['name' => 'Calças fitness']);
    $color = CatalogValue::factory()->create(['name' => 'Preto oficial']);

    $this->artisan('marketplaces:map-domain', ['marketplace' => 'mercado_livre', 'category' => 'MLB101', 'catalog_category_id' => $category->id, '--attribute' => 'color', '--external-attribute' => 'COLOR', '--value' => $color->id, '--external-value' => '52049'])->assertSuccessful();
    (new SyncMarketplaceCategory('mercado_livre', 'MLB101'))->handle();

    $this->assertDatabaseHas('marketplace_categories', ['external_id' => 'MLB101', 'catalog_category_id' => $category->id]);
    $this->assertDatabaseHas('marketplace_attribute_values', ['external_id' => '52049', 'catalog_value_id' => $color->id]);
});

test('a color cannot accidentally be mapped to a size by the maintenance command', function () {
    fitnessTaxonomyFixture();
    (new SyncMarketplaceCategory('mercado_livre', 'MLB101'))->handle();
    $category = CatalogCategory::query()->sole();
    $size = CatalogValue::query()->where('attribute', 'size')->sole();
    $color = CatalogValue::query()->where('attribute', 'color')->sole();

    $this->artisan('marketplaces:map-domain', ['marketplace' => 'mercado_livre', 'category' => 'MLB101', 'catalog_category_id' => $category->id, '--attribute' => 'color', '--external-attribute' => 'COLOR', '--value' => $size->id, '--external-value' => '52049'])->assertFailed();

    $this->assertDatabaseHas('marketplace_attribute_values', ['external_id' => '52049', 'catalog_value_id' => $color->id]);
});
