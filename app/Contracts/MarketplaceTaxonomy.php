<?php

namespace App\Contracts;

interface MarketplaceTaxonomy
{
    public function forConnection(?int $connectionId): static;

    /** @return list<array{id: string, name: string}> */
    public function roots(): array;

    /** @return array<string, mixed> */
    public function technicalSpecs(string $externalId): array;

    /** @return array<mixed> */
    public function reference(string $code): array;

    /** @return array<string, mixed> */
    public function category(string $externalId): array;

    /** @return list<array<string, mixed>> */
    public function attributes(string $externalId): array;
}
