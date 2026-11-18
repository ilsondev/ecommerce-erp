<?php

use App\Enums\TenantRole;
use App\Models\CatalogCategory;
use App\Models\CatalogValue;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function fitnessGradeRows(Product $product): array
{
    $category = CatalogCategory::factory()->published()->create();
    $product->update(['catalog_category_id' => $category->id]);
    $color = CatalogValue::factory()->availableIn($category)->create(['name' => 'Rosa', 'attribute' => 'color']);
    $size = CatalogValue::factory()->availableIn($category)->create(['name' => 'M', 'attribute' => 'size']);

    return [
        ['id' => null, 'sku' => 'LEGGING-ROSA-M', 'color' => 'Rosa Chiclete', 'size' => 'M', 'color_value_id' => $color->id, 'size_value_id' => $size->id, 'barcode' => '0400000000008', 'price' => null, 'is_active' => true],
        ['id' => null, 'sku' => 'LEGGING-ROSA-G', 'color' => 'Rosa Chiclete', 'size' => 'G', 'color_value_id' => $color->id, 'size_value_id' => $size->id, 'barcode' => null, 'price' => '109.90', 'is_active' => true],
    ];
}

test('a product owns its grade with nominal colors and canonical values without creating more products', function () {
    $user = User::factory()->create();
    $product = Product::factory()->for($user->currentTenant)->create();
    $rows = fitnessGradeRows($product);

    $this->actingAs($user)->put(route('products.variants.update', [$user->currentTenant, $product]), ['variants' => $rows])->assertRedirect();

    $this->assertDatabaseCount('products', 1);
    $this->assertDatabaseCount('product_variants', 2);
    $this->assertDatabaseHas('product_variants', ['product_id' => $product->id, 'tenant_id' => $product->tenant_id, 'color' => 'Rosa Chiclete', 'color_value_id' => $rows[0]['color_value_id'], 'price' => null, 'stock_quantity' => 0, 'barcode_is_internal' => true]);
    $this->get(route('products.edit', [$user->currentTenant, $product]))->assertInertia(fn (Assert $page) => $page->has('variants', 2)->has('colors', 1)->where('variants.1.price', '109.90'));
});

test('saving the first grade explicitly allocates existing stock and preserves history', function () {
    $user = User::factory()->create();
    $product = Product::factory()->for($user->currentTenant)->create();
    $this->actingAs($user)->post(route('products.stock-movements.store', [$user->currentTenant, $product]), ['quantity' => 12, 'reason' => 'Saldo anterior', 'idempotency_key' => Str::uuid()->toString()])->assertRedirect();
    $rows = fitnessGradeRows($product);

    $this->put(route('products.variants.update', [$user->currentTenant, $product]), ['variants' => $rows, 'stock_destination_index' => 1])->assertRedirect();

    $this->assertDatabaseHas('products', ['id' => $product->id, 'stock_quantity' => 12]);
    $this->assertDatabaseHas('product_variants', ['sku' => 'LEGGING-ROSA-G', 'stock_quantity' => 12]);
    $this->assertDatabaseHas('product_variants', ['sku' => 'LEGGING-ROSA-M', 'stock_quantity' => 0]);
    $this->assertDatabaseHas('stock_movements', ['reason' => 'Saldo anterior', 'quantity' => 12, 'product_variant_id' => null]);
    $this->assertDatabaseHas('stock_movements', ['quantity' => 0, 'variant_balance_after' => 12, 'balance_after' => 12]);
});

test('existing stock is never assigned implicitly when creating a grade', function () {
    $user = User::factory()->create();
    $product = Product::factory()->for($user->currentTenant)->create(['stock_quantity' => 5]);
    $rows = fitnessGradeRows($product);

    $this->actingAs($user)->put(route('products.variants.update', [$user->currentTenant, $product]), ['variants' => $rows])->assertSessionHasErrors('stock_destination_index');

    $this->assertDatabaseCount('product_variants', 0);
    $this->assertDatabaseHas('products', ['id' => $product->id, 'stock_quantity' => 5]);
});

test('invalid grades roll back every row', function (string $case, string $error) {
    $user = User::factory()->create();
    $product = Product::factory()->for($user->currentTenant)->create();
    $rows = fitnessGradeRows($product);
    match ($case) {
        'duplicate combination' => $rows[1]['size'] = ' m ',
        'missing standard color' => $rows[1]['color_value_id'] = null,
        'wrong standard type' => $rows[1]['color_value_id'] = $rows[1]['size_value_id'],
        'missing standard size' => $rows[1]['size_value_id'] = null,
        'duplicate SKU' => $rows[1]['sku'] = mb_strtolower($rows[0]['sku']),
        'negative price' => $rows[1]['price'] = '-1',
        'stock injection' => $rows[1]['stock_quantity'] = 999,
        'invalid barcode' => $rows[1]['barcode'] = '1234567890123',
    };

    $this->actingAs($user)->put(route('products.variants.update', [$user->currentTenant, $product]), ['variants' => $rows])->assertSessionHasErrors($error);

    $this->assertDatabaseCount('product_variants', 0);
})->with([
    ['duplicate combination', 'variants.1.size'], ['missing standard color', 'variants.1.color_value_id'],
    ['wrong standard type', 'variants.1.color_value_id'], ['missing standard size', 'variants.1.size_value_id'],
    ['duplicate SKU', 'variants.0.sku'], ['negative price', 'variants.1.price'],
    ['stock injection', 'variants.1'], ['invalid barcode', 'variants.1.barcode'],
]);

test('grade values must be available in the selected category', function () {
    $user = User::factory()->create();
    $product = Product::factory()->for($user->currentTenant)->create();
    $rows = fitnessGradeRows($product);
    $rows[1]['color_value_id'] = CatalogValue::factory()->availableIn(CatalogCategory::factory()->published()->create())->create()->id;

    $this->actingAs($user)->put(route('products.variants.update', [$user->currentTenant, $product]), ['variants' => $rows])->assertSessionHasErrors('variants.1.color_value_id');

    $this->assertDatabaseCount('product_variants', 0);
});

test('stock movements track the chosen variant and total and cannot overdraw a different size', function () {
    $user = User::factory()->create();
    $product = Product::factory()->for($user->currentTenant)->create();
    $variants = ProductVariant::factory()->count(2)->for($product)->create();
    $url = route('products.stock-movements.store', [$user->currentTenant, $product]);
    $data = ['product_variant_id' => $variants[0]->id, 'quantity' => 10, 'reason' => 'Entrada', 'idempotency_key' => Str::uuid()->toString()];

    $this->actingAs($user)->post($url, $data)->assertRedirect();
    $this->post($url, $data)->assertRedirect();
    $this->post($url, [...$data, 'product_variant_id' => $variants[1]->id])->assertSessionHasErrors('idempotency_key');
    $this->post($url, [...$data, 'quantity' => -1, 'product_variant_id' => $variants[1]->id, 'idempotency_key' => Str::uuid()->toString()])->assertSessionHasErrors('quantity');
    $this->post($url, [...$data, 'quantity' => -3, 'reason' => 'Venda', 'idempotency_key' => Str::uuid()->toString()])->assertRedirect();

    $this->assertDatabaseHas('products', ['id' => $product->id, 'stock_quantity' => 7]);
    $this->assertDatabaseHas('product_variants', ['id' => $variants[0]->id, 'stock_quantity' => 7]);
    $this->assertDatabaseHas('product_variants', ['id' => $variants[1]->id, 'stock_quantity' => 0]);
    $this->assertDatabaseCount('stock_movements', 2);
    $this->assertDatabaseHas('stock_movements', ['product_variant_id' => $variants[0]->id, 'variant_balance_after' => 10, 'balance_after' => 10]);
});

test('stock requests require an active variant belonging to the product', function (string $case) {
    $user = User::factory()->create();
    $product = Product::factory()->for($user->currentTenant)->create();
    $variant = ProductVariant::factory()->for($product)->create(['is_active' => false]);
    $id = match ($case) {
        'missing' => null, 'inactive' => $variant->id, 'another product' => ProductVariant::factory()->create()->id,
    };

    $this->actingAs($user)->post(route('products.stock-movements.store', [$user->currentTenant, $product]), ['product_variant_id' => $id, 'quantity' => 1, 'reason' => 'Entrada', 'idempotency_key' => Str::uuid()->toString()])->assertSessionHasErrors('product_variant_id');

    $this->assertDatabaseCount('stock_movements', 0);
})->with(['missing', 'inactive', 'another product']);

test('variants with stock cannot be deactivated and existing rows cannot disappear', function () {
    $user = User::factory()->create();
    $product = Product::factory()->for($user->currentTenant)->create();
    $rows = fitnessGradeRows($product);
    $url = route('products.variants.update', [$user->currentTenant, $product]);
    $this->actingAs($user)->put($url, ['variants' => $rows])->assertRedirect();
    $saved = $product->variants()->get();
    $rows[0]['id'] = $saved[0]->id;
    $rows[1]['id'] = $saved[1]->id;
    $saved[0]->forceFill(['stock_quantity' => 2])->save();
    $rows[0]['is_active'] = false;

    $this->put($url, ['variants' => $rows])->assertSessionHasErrors('variants.0.is_active');
    $this->put($url, ['variants' => [$rows[1]]])->assertSessionHasErrors('variants');

    $this->assertDatabaseHas('product_variants', ['id' => $saved[0]->id, 'is_active' => true, 'stock_quantity' => 2]);
});

test('another product cannot reuse a variant SKU even after deactivation', function () {
    $user = User::factory()->create();
    ProductVariant::factory()->for(Product::factory()->for($user->currentTenant))->create(['sku' => 'RESERVADO', 'is_active' => false]);

    $this->actingAs($user)->post(route('products.store', $user->currentTenant), ['sku' => 'RESERVADO', 'name' => 'Outro', 'price' => '10'])->assertSessionHasErrors('sku');

    $this->assertDatabaseCount('products', 1);
});

test('grade updates respect product scope and manager permission', function () {
    $user = User::factory()->create();
    $product = Product::factory()->for($user->currentTenant)->create();
    $other = Product::factory()->create();
    $this->actingAs($user)->put(route('products.variants.update', [$user->currentTenant, $other]), [])->assertNotFound();
    $user->currentTenant->members()->updateExistingPivot($user->id, ['role' => TenantRole::Member->value]);

    $this->put(route('products.variants.update', [$user->currentTenant, $product]), [])->assertForbidden();

    $this->assertDatabaseCount('product_variants', 0);
});

test('grade edits preserve balances and allow zero-stock variations to be reactivated', function () {
    $user = User::factory()->create();
    $product = Product::factory()->for($user->currentTenant)->create(['price' => '99.90']);
    $rows = fitnessGradeRows($product);
    $url = route('products.variants.update', [$user->currentTenant, $product]);
    $this->actingAs($user)->put($url, ['variants' => $rows])->assertRedirect();
    $variants = $product->variants()->get();
    $rows[0]['id'] = $variants[0]->id;
    $rows[1]['id'] = $variants[1]->id;
    $rows[1]['is_active'] = false;
    $this->put($url, ['variants' => $rows])->assertRedirect();
    $this->assertDatabaseHas('product_variants', ['id' => $variants[1]->id, 'is_active' => false]);
    $rows[1]['is_active'] = true;
    $rows[0]['price'] = '89.90';

    $this->put($url, ['variants' => $rows])->assertRedirect();

    $this->assertDatabaseHas('product_variants', ['id' => $variants[1]->id, 'is_active' => true, 'stock_quantity' => 0]);
    $this->assertDatabaseHas('product_variants', ['id' => $variants[0]->id, 'price' => '89.90', 'stock_quantity' => 0]);
    $this->assertDatabaseCount('product_variants', 2);
});

test('the variant price falls back to the current product price only when no override exists', function () {
    $product = Product::factory()->create(['price' => '99.90']);
    $inherited = ProductVariant::factory()->for($product)->create();
    $override = ProductVariant::factory()->for($product)->create(['price' => '109.90']);
    $product->update(['price' => '89.90']);

    expect($inherited->effectivePrice())->toBe('89.90');
    expect($override->effectivePrice())->toBe('109.90');
});

test('the catalog can find a product by a variation SKU without leaking another tenant', function () {
    $user = User::factory()->create();
    $product = Product::factory()->for($user->currentTenant)->create();
    ProductVariant::factory()->for($product)->create(['sku' => 'GRADE-BUSCAVEL']);
    ProductVariant::factory()->create(['sku' => 'GRADE-BUSCAVEL']);

    $this->actingAs($user)->get(route('products.index', [$user->currentTenant, 'search' => 'GRADE-BUSCAVEL']))->assertOk()->assertInertia(fn (Assert $page) => $page->has('products.data', 1)->where('products.data.0.id', $product->id));
});
