<?php

namespace App\Console\Commands;

use App\Contracts\MarketplaceTaxonomy;
use App\Jobs\FinalizeMarketplaceDomains;
use App\Jobs\SyncMarketplaceCategory;
use App\Jobs\SyncMarketplaceReferences;
use App\Models\MarketplaceConnection;
use App\Models\MarketplaceReferenceSet;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class SyncMarketplaceTaxonomy extends Command
{
    protected $signature = 'marketplaces:sync-taxonomy {marketplace=mercado_livre} {--category=* : Import only these category IDs and their descendants} {--connection= : ID of an authorized marketplace connection} {--export : Generate the offline seeder snapshot after every import job completes} {--refresh : Refresh previously imported categories}';

    protected $description = 'Queue official marketplace categories, attributes and domain values';

    public function handle(): int
    {
        $marketplace = $this->argument('marketplace');
        $driverClass = config('marketplaces.taxonomy_drivers.'.$marketplace);
        if (! is_string($driverClass) || ! is_a($driverClass, MarketplaceTaxonomy::class, true)) {
            $this->components->error('Marketplace sem importador de domínios.');

            return self::FAILURE;
        }
        $connectionId = $this->option('connection') ?? config('marketplaces.reference_connection_id');
        $connection = is_numeric($connectionId) ? MarketplaceConnection::query()->where('marketplace', $marketplace)->where('status', 'connected')->find((int) $connectionId) : null;
        if (! $connection) {
            $this->components->error('Conecte uma conta do Mercado Livre e selecione seu ID usando --connection=ID.');

            return self::FAILURE;
        }
        $connectionId = $connection->id;
        $categories = $this->option('category');
        try {
            if ($categories === []) {
                $driver = app($driverClass);
                if (! $driver instanceof MarketplaceTaxonomy) {
                    throw new InvalidArgumentException('Importador de domínios inválido.');
                }
                $roots = $driver->forConnection($connectionId)->roots();
                $categories = array_column($roots, 'id');
                MarketplaceReferenceSet::query()->updateOrCreate(['marketplace' => $marketplace, 'code' => 'category_roots'], ['name' => 'Categorias raiz', 'payload' => $roots, 'synced_at' => now()]);
            }
            foreach ($categories as $id) {
                if ($marketplace === 'mercado_livre' && ! preg_match('/^MLB[0-9]+$/', $id)) {
                    throw new InvalidArgumentException('Use IDs de categorias do Mercado Livre Brasil (MLB...).');
                }
            }
        } catch (RequestException|ConnectionException|InvalidArgumentException|ValidationException $exception) {
            $this->components->error($exception instanceof InvalidArgumentException ? $exception->getMessage() : 'Não foi possível consultar o Mercado Livre. Verifique o token e tente novamente.');

            return self::FAILURE;
        }
        foreach (['currencies', 'listing_types', 'listing_exposures', 'site'] as $reference) {
            SyncMarketplaceReferences::dispatch($marketplace, $reference, $connectionId);
        }
        foreach ($categories as $id) {
            SyncMarketplaceCategory::dispatch($marketplace, $id, true, $connectionId);
        }
        if ($this->option('export')) {
            FinalizeMarketplaceDomains::dispatch();
        }
        $this->components->info('Importação enviada à fila marketplaces. Os dados serão disponibilizados após o processamento.');

        return self::SUCCESS;
    }
}
