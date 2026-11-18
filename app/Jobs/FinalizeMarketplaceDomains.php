<?php

namespace App\Jobs;

use App\Services\Marketplaces\MarketplaceDomainSnapshot;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class FinalizeMarketplaceDomains implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 90;

    public int $maxExceptions = 1;

    public int $uniqueFor = 604800;

    public function __construct(public ?string $directory = null)
    {
        $this->onQueue('marketplaces');
    }

    public function uniqueId(): string
    {
        return 'mercado_livre:domain-snapshot';
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addDays(3);
    }

    public function handle(MarketplaceDomainSnapshot $snapshot): void
    {
        $importPayload = function (Builder $query): void {
            foreach ([SyncMarketplaceCategory::class, SyncMarketplaceReferences::class, SyncMarketplaceTechnicalSpecs::class] as $class) {
                $query->orWhere('payload', 'like', '%'.class_basename($class).'%');
            }
        };
        if (DB::table('jobs')->where('queue', 'marketplaces')->where($importPayload)->exists()) {
            $this->release(60);

            return;
        }
        if (DB::table('failed_jobs')->where('queue', 'marketplaces')->where($importPayload)->exists()) {
            throw new RuntimeException('A carga de domínios possui tarefas com falha. Corrija e reprocesse essas tarefas antes de gerar o snapshot completo.');
        }
        $manifest = $snapshot->export($this->directory ?? database_path('seeders/data/mercado-livre'));
        Log::info('Snapshot oficial do Mercado Livre concluído.', ['records' => $manifest['records'], 'complete' => $manifest['complete']]);
    }
}
