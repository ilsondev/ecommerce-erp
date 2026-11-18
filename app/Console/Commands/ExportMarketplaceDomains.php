<?php

namespace App\Console\Commands;

use App\Services\Marketplaces\MarketplaceDomainSnapshot;
use Illuminate\Console\Command;
use RuntimeException;

class ExportMarketplaceDomains extends Command
{
    protected $signature = 'marketplaces:export-domains {--path= : Snapshot directory} {--allow-partial : Explicitly export an incomplete snapshot for development}';

    protected $description = 'Export the official ML catalog into a checksummed offline seeder snapshot';

    public function handle(MarketplaceDomainSnapshot $snapshot): int
    {
        try {
            $manifest = $snapshot->export($this->option('path') ?? database_path('seeders/data/mercado-livre'), $this->option('allow-partial'));
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->components->info('Snapshot gerado: '.$manifest['records'].' registros. Carga '.($manifest['complete'] ? 'completa' : 'PARCIAL').'.');

        return self::SUCCESS;
    }
}
