<?php

namespace App\Jobs;

use App\Contracts\MarketplaceTaxonomy;
use App\Models\MarketplaceReferenceSet;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use InvalidArgumentException;

class SyncMarketplaceReferences implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 22;

    public int $maxExceptions = 5;

    public int $uniqueFor = 3600;

    /** @var list<int> */
    public array $backoff = [30, 120, 600];

    public function __construct(public string $marketplace, public string $code, public ?int $connectionId = null)
    {
        $this->onQueue('marketplaces');
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addDay();
    }

    /** @return list<RateLimited> */
    public function middleware(): array
    {
        return [new RateLimited('marketplace-taxonomy')];
    }

    public function uniqueId(): string
    {
        return $this->marketplace.':reference'.$this->code;
    }

    public function handle(): void
    {
        $class = config('marketplaces.taxonomy_drivers.'.$this->marketplace);
        if (! is_string($class) || ! is_a($class, MarketplaceTaxonomy::class, true)) {
            throw new InvalidArgumentException('Importador indisponível para este marketplace.');
        }
        $driver = app($class)->forConnection($this->connectionId);
        $payload = $driver->reference($this->code);
        MarketplaceReferenceSet::query()->updateOrCreate(['marketplace' => $this->marketplace, 'code' => $this->code], ['name' => $this->code, 'payload' => $payload, 'synced_at' => now()]);
    }
}
