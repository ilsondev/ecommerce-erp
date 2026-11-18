<?php

use App\Actions\Products\GenerateInternalBarcode;
use App\Enums\TenantRole;
use App\Models\Product;
use App\Models\User;
use App\Services\Gtin;
use Random\Engine\Mt19937;
use Random\Randomizer;

beforeEach(function () {
    $this->app->instance(Randomizer::class, new Randomizer(new Mt19937(42)));
});

test('owners can generate an internal EAN without creating a product', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson(route('products.internal-barcode', $user->currentTenant))->assertOk()
        ->assertJsonPath('barcode_is_internal', true);

    $barcode = $response->json('barcode');
    expect($barcode)->toBeString()->toHaveLength(13)->toStartWith('04');
    expect((new Gtin)->isValid($barcode))->toBeTrue();
    $this->assertDatabaseCount('products', 0);
});

test('generation skips codes already used by archived products in the tenant', function () {
    $user = User::factory()->create();
    $first = (new GenerateInternalBarcode(new Gtin, new Randomizer(new Mt19937(42))))->handle($user->currentTenant);
    Product::factory()->for($user->currentTenant)->archived()->create(['barcode' => $first]);

    $response = $this->actingAs($user)->postJson(route('products.internal-barcode', $user->currentTenant))->assertOk();

    expect($response->json('barcode'))->not->toBe($first);
    expect((new Gtin)->isValid($response->json('barcode')))->toBeTrue();
});

test('members cannot generate internal barcodes', function () {
    $user = User::factory()->create();
    $tenant = $user->currentTenant;
    $tenant->members()->updateExistingPivot($user->id, ['role' => TenantRole::Member->value]);

    $this->actingAs($user)->postJson(route('products.internal-barcode', $tenant))->assertForbidden();
});

test('users cannot generate internal barcodes for another tenant', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $this->actingAs($user)->postJson(route('products.internal-barcode', $otherUser->currentTenant))->assertForbidden();
});

test('guests cannot generate internal barcodes', function () {
    $user = User::factory()->create();

    $this->postJson(route('products.internal-barcode', $user->currentTenant))->assertUnauthorized();
});

test('generated codes are saved as internal even when the request claims otherwise', function () {
    $user = User::factory()->create();
    $barcode = app(GenerateInternalBarcode::class)->handle($user->currentTenant);

    $this->actingAs($user)->post(route('products.store', $user->currentTenant), [
        'sku' => 'LEGGING-PRETA-P', 'name' => 'Legging preta P', 'price' => '89.90',
        'barcode' => $barcode, 'barcode_is_internal' => false,
    ])->assertRedirect();

    $this->assertDatabaseHas('products', ['sku' => 'LEGGING-PRETA-P', 'barcode' => $barcode, 'barcode_is_internal' => true]);
});

test('official format codes cannot be mislabeled as internal by the request', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('products.store', $user->currentTenant), [
        'sku' => 'PRODUTO-01', 'name' => 'Produto', 'price' => '10',
        'barcode' => '4006381333931', 'barcode_is_internal' => true,
    ])->assertRedirect();

    $this->assertDatabaseHas('products', ['sku' => 'PRODUTO-01', 'barcode' => '4006381333931', 'barcode_is_internal' => false]);
});

test('products manufactured without GTIN can be saved with an empty barcode', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('products.store', $user->currentTenant), [
        'sku' => 'TOP-AZUL-M', 'name' => 'Top azul M', 'price' => '59.90', 'barcode' => '',
    ])->assertRedirect();

    $this->assertDatabaseHas('products', ['sku' => 'TOP-AZUL-M', 'barcode' => null, 'barcode_is_internal' => false]);
});

test('a barcode with an incorrect check digit cannot be saved', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('products.store', $user->currentTenant), [
        'sku' => 'TOP-AZUL-M', 'name' => 'Top azul M', 'price' => '59.90', 'barcode' => '4006381333932',
    ])->assertSessionHasErrors(['barcode' => 'Informe um EAN/GTIN com 8, 12, 13 ou 14 dígitos e dígito verificador correto.']);

    $this->assertDatabaseCount('products', 0);
});

test('clearing an internal barcode also clears its internal marker', function () {
    $user = User::factory()->create();
    $product = Product::factory()->for($user->currentTenant)->create(['barcode' => '0400000000008', 'barcode_is_internal' => true]);

    $this->actingAs($user)->patch(route('products.update', [$user->currentTenant, $product]), [
        'sku' => $product->sku, 'name' => $product->name, 'price' => $product->price, 'barcode' => '',
    ])->assertRedirect();

    $this->assertDatabaseHas('products', ['id' => $product->id, 'barcode' => null, 'barcode_is_internal' => false]);
});
