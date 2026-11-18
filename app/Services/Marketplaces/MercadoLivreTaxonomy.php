<?php

namespace App\Services\Marketplaces;

use App\Contracts\MarketplaceTaxonomy;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use UnexpectedValueException;

class MercadoLivreTaxonomy implements MarketplaceTaxonomy
{
    private ?int $connectionId = null;

    public function __construct(private MercadoLivreAccessToken $tokens) {}

    public function forConnection(?int $connectionId): static
    {
        $driver = clone $this;
        $driver->connectionId = $connectionId;

        return $driver;
    }

    public function roots(): array
    {
        $roots = [];
        foreach ($this->get('/sites/MLB/categories') as $category) {
            if (! is_array($category) || ! is_string($category['id'] ?? null) || ! is_string($category['name'] ?? null)) {
                throw new UnexpectedValueException('Lista de categorias inválida.');
            }
            $roots[] = ['id' => $category['id'], 'name' => $category['name']];
        }

        return $roots;
    }

    public function category(string $externalId): array
    {
        $this->validateId($externalId);

        return $this->get('/categories/'.$externalId);
    }

    public function technicalSpecs(string $externalId): array
    {
        $this->validateId($externalId);

        return ['input' => $this->get('/categories/'.$externalId.'/technical_specs/input'), 'output' => $this->get('/categories/'.$externalId.'/technical_specs/output')];
    }

    public function reference(string $code): array
    {
        $path = match ($code) {
            'currencies' => '/currencies', 'listing_types' => '/sites/MLB/listing_types',
            'listing_exposures' => '/sites/MLB/listing_exposures', 'site' => '/sites/MLB',
            'category_roots' => '/sites/MLB/categories',
            default => throw new InvalidArgumentException('Referência de catálogo desconhecida.'),
        };

        return $this->get($path);
    }

    public function attributes(string $externalId): array
    {
        $this->validateId($externalId);

        $attributes = [];
        foreach ($this->get('/categories/'.$externalId.'/attributes') as $attribute) {
            if (! is_array($attribute) || ! is_string($attribute['id'] ?? null) || ! is_string($attribute['name'] ?? null) || ! is_array($attribute['values'] ?? []) || ! is_array($attribute['tags'] ?? [])) {
                throw new UnexpectedValueException('Lista de atributos inválida.');
            }
            $normalized = [];
            foreach ($attribute as $key => $value) {
                if (! is_string($key)) {
                    throw new UnexpectedValueException('Campo de atributo inválido.');
                }
                $normalized[$key] = $value;
            }
            $attributes[] = $normalized;
        }

        return $attributes;
    }

    private function validateId(string $externalId): void
    {
        if (! preg_match('/^MLB[0-9]+$/', $externalId)) {
            throw new InvalidArgumentException('Informe uma categoria do Mercado Livre Brasil.');
        }
    }

    /** @return array<mixed> */
    private function get(string $path): array
    {
        $token = $this->tokens->token($this->connectionId);
        $response = Http::baseUrl('https://api.mercadolibre.com')->acceptJson()->withToken($token)
            ->connectTimeout(2)->timeout(5)->get($path)->throw()->json();
        if (! is_array($response)) {
            throw new UnexpectedValueException('O marketplace retornou uma taxonomia inválida.');
        }

        return $response;
    }
}
