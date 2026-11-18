<?php

namespace Database\Seeders;

use App\Services\Marketplaces\MarketplaceDomainSnapshot;
use Illuminate\Database\Seeder;

class MercadoLivreDomainSeeder extends Seeder
{
    public function run(): void
    {
        $count = app(MarketplaceDomainSnapshot::class)->restore(config('marketplaces.domain_snapshot_path', database_path('seeders/data/mercado-livre')));
        $this->command?->info('Domínios oficiais restaurados: '.$count.' registros.');
    }
}
