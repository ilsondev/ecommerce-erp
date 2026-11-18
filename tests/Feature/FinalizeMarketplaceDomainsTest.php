<?php

use App\Jobs\FinalizeMarketplaceDomains;
use App\Jobs\SyncMarketplaceCategory;
use App\Jobs\SyncMarketplaceTechnicalSpecs;
use App\Models\CatalogCategory;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceReferenceSet;
use App\Services\Marketplaces\MarketplaceDomainSnapshot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

test('snapshot finalization waits for delayed and reserved import jobs', function () {
    Storage::fake('local');
    DB::table('jobs')->insert(['queue' => 'marketplaces', 'payload' => json_encode(['displayName' => SyncMarketplaceCategory::class]), 'attempts' => 1, 'reserved_at' => null, 'available_at' => now()->addMinute()->timestamp, 'created_at' => now()->timestamp]);
    $directory = Storage::disk('local')->path('domains');
    $job = (new FinalizeMarketplaceDomains($directory))->withFakeQueueInteractions();

    $job->handle(app(MarketplaceDomainSnapshot::class));

    $job->assertReleased(60);
    Storage::disk('local')->assertMissing('domains/manifest.json');
});

test('failed domain imports prevent publishing a complete snapshot', function () {
    Storage::fake('local');
    DB::table('failed_jobs')->insert(['uuid' => Str::uuid()->toString(), 'connection' => 'database', 'queue' => 'marketplaces', 'payload' => json_encode(['displayName' => SyncMarketplaceTechnicalSpecs::class]), 'exception' => 'Import failure', 'failed_at' => now()]);
    $job = new FinalizeMarketplaceDomains(Storage::disk('local')->path('domains'));

    expect(fn () => $job->handle(app(MarketplaceDomainSnapshot::class)))->toThrow(RuntimeException::class);

    Storage::disk('local')->assertMissing('domains/manifest.json');
});

test('a completed domain import automatically produces a checksummed offline seeder snapshot', function () {
    Storage::fake('local');
    $category = CatalogCategory::factory()->published()->create(['name' => 'Leggings']);
    MarketplaceCategory::query()->where('catalog_category_id', $category->id)->update(['raw_payload' => ['id' => 'MLB'.$category->id, 'name' => 'Leggings', 'children_categories' => []], 'technical_specs' => []]);
    foreach (MarketplaceDomainSnapshot::ReferenceCodes as $code) {
        MarketplaceReferenceSet::query()->create(['marketplace' => 'mercado_livre', 'code' => $code, 'name' => $code, 'payload' => $code === 'category_roots' ? [['id' => 'MLB'.$category->id, 'name' => 'Leggings']] : [], 'synced_at' => now()]);
    }
    $directory = Storage::disk('local')->path('domains');
    $job = (new FinalizeMarketplaceDomains($directory))->withFakeQueueInteractions();

    $job->handle(app(MarketplaceDomainSnapshot::class));

    $job->assertNotReleased();
    Storage::disk('local')->assertExists(['domains/manifest.json', 'domains/catalog.ndjson.gz']);
    $manifest = json_decode(Storage::disk('local')->get('domains/manifest.json'), true);
    expect($manifest['complete'])->toBeTrue();
    expect($manifest['records'])->toBe(6);
    expect($manifest['sha256'])->toBe(hash_file('sha256', $directory.'/catalog.ndjson.gz'));
});
