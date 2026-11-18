<?php

namespace App\Jobs;

use App\Contracts\MarketplaceTaxonomy;
use App\Models\MarketplaceCategory;
use App\Services\Marketplaces\ImportMarketplaceCategory;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use InvalidArgumentException;
use Throwable;
use UnexpectedValueException;

class SyncMarketplaceCategory implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 22;

    public int $maxExceptions = 5;

    public int $uniqueFor = 3600;

    /** @var list<int> */
    public array $backoff = [30, 120, 600];

    public function __construct(public string $marketplace, public string $externalId, public bool $recursive = false, public ?int $connectionId = null)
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
        return $this->marketplace.':'.$this->externalId.':'.(int) $this->recursive;
    }

    public function handle(): void
    {
        $driverClass = config('marketplaces.taxonomy_drivers.'.$this->marketplace);
        if (! is_string($driverClass) || ! is_a($driverClass, MarketplaceTaxonomy::class, true)) {
            throw new InvalidArgumentException('Marketplace sem importador de domínios.');
        }
        $driver = app($driverClass)->forConnection($this->connectionId);
        $data = $driver->category($this->externalId);
        if (($data['id'] ?? null) !== $this->externalId || ! is_string($data['name'] ?? null) || ! is_array($data['children_categories'] ?? null)) {
            throw new UnexpectedValueException('Categoria retornada pelo marketplace é inválida.');
        }
        $children = $data['children_categories'];
        $attributes = $children === [] ? $driver->attributes($this->externalId) : [];
        $path = $data['path_from_root'] ?? [];
        app(ImportMarketplaceCategory::class)->handle($this->marketplace, $data, $attributes);
        if ($children === []) {
            SyncMarketplaceTechnicalSpecs::dispatch($this->marketplace, $this->externalId, $this->connectionId);
        }
        if ($this->recursive) {
            foreach ($children as $child) {
                self::dispatch($this->marketplace, $child['id'], true, $this->connectionId);
            }
        }
    }

    public function failed(?Throwable $exception): void
    {
        MarketplaceCategory::query()->where('marketplace', $this->marketplace)->where('external_id', $this->externalId)->update(['sync_status' => 'failed']);
    }
}
