<?php

namespace App\Services\Marketplaces;

use App\Models\MarketplaceCategory;
use App\Models\MarketplaceReferenceSet;
use Generator;
use Illuminate\Support\Facades\File;
use RuntimeException;

class MarketplaceDomainSnapshot
{
    public const ReferenceCodes = ['category_roots', 'currencies', 'listing_types', 'listing_exposures', 'site'];

    /** @return array<string, mixed> */
    public function export(string $directory, bool $allowPartial = false): array
    {
        File::ensureDirectoryExists($directory);
        $path = $directory.'/catalog.ndjson.gz';
        $temporary = tempnam($directory, '.domains-');
        if ($temporary === false) {
            throw new RuntimeException('Não foi possível criar o snapshot.');
        }
        $stream = gzopen($temporary, 'wb6');
        if ($stream === false) {
            throw new RuntimeException('Não foi possível comprimir o snapshot.');
        }
        $count = 0;
        $complete = true;
        try {
            $references = MarketplaceReferenceSet::query()->where('marketplace', 'mercado_livre')->get();
            if (array_diff(self::ReferenceCodes, $references->pluck('code')->all()) !== []) {
                $complete = false;
            }
            foreach ($references as $reference) {
                $this->write($stream, ['type' => 'reference', 'code' => $reference->code, 'name' => $reference->name, 'payload' => $reference->payload]);
                $count++;
            }
            $ids = MarketplaceCategory::query()->where('marketplace', 'mercado_livre')->where('sync_status', 'ready')->pluck('external_id')->all();
            $roots = $references->firstWhere('code', 'category_roots')->payload ?? [];
            if ($ids === [] || array_diff(array_column($roots, 'id'), $ids) !== []) {
                $complete = false;
            }
            foreach (MarketplaceCategory::query()->where('marketplace', 'mercado_livre')->where('sync_status', 'ready')->with('attributes')->lazyById(25) as $category) {
                if ($category->raw_payload === null || ($category->is_leaf && $category->technical_specs === null) || array_diff(array_column($category->raw_payload['children_categories'] ?? [], 'id'), $ids) !== []) {
                    $complete = false;
                }
                $attributes = $category->attributes->where('is_active', true)->pluck('raw_payload')->all();
                if (in_array(null, $attributes, true)) {
                    $complete = false;
                }
                $this->write($stream, ['type' => 'category', 'category' => $category->raw_payload, 'attributes' => $attributes, 'technical_specs' => $category->technical_specs]);
                $count++;
            }
            if (! $complete && ! $allowPartial) {
                throw new RuntimeException('A carga está incompleta. Aguarde todas as categorias, fichas técnicas e referências antes de exportar o seeder.');
            }
            gzclose($stream);
            $stream = null;
            $manifest = ['schema_version' => 1, 'marketplace' => 'mercado_livre', 'site' => 'MLB', 'source' => 'https://api.mercadolibre.com', 'complete' => $complete, 'records' => $count, 'sha256' => hash_file('sha256', $temporary), 'exported_at' => now()->toIso8601String()];
            File::move($temporary, $path);
            File::replace($directory.'/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");

            return $manifest;
        } finally {
            if (is_resource($stream)) {
                gzclose($stream);
            }
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    public function restore(string $directory, bool $allowPartial = false): int
    {
        $manifestPath = $directory.'/manifest.json';
        $path = $directory.'/catalog.ndjson.gz';
        if (! is_file($manifestPath) || ! is_file($path)) {
            throw new RuntimeException('Snapshot oficial ausente. Conclua a carga autenticada e execute marketplaces:export-domains para gerar os dados do seeder.');
        }
        $manifest = json_decode(File::get($manifestPath), true, flags: JSON_THROW_ON_ERROR);
        $checksum = hash_file('sha256', $path);
        if (! is_string($checksum)) {
            throw new RuntimeException('Não foi possível verificar o checksum do snapshot.');
        }
        if (! is_array($manifest) || ($manifest['schema_version'] ?? null) !== 1 || ($manifest['marketplace'] ?? null) !== 'mercado_livre' || ($manifest['site'] ?? null) !== 'MLB' || ! is_int($manifest['records'] ?? null) || ! is_string($manifest['sha256'] ?? null) || (! $allowPartial && ($manifest['complete'] ?? false) !== true) || ! hash_equals($manifest['sha256'], $checksum)) {
            throw new RuntimeException('Snapshot incompatível, incompleto ou com checksum inválido. Nenhum dado foi importado.');
        }
        $count = 0;
        foreach ($this->records($path) as $record) {
            $this->validateRecord($record);
            $count++;
        }
        if ($count !== $manifest['records']) {
            throw new RuntimeException('A contagem de registros não corresponde ao manifesto.');
        }
        $importer = app(ImportMarketplaceCategory::class);
        foreach ($this->records($path) as $record) {
            if ($record['type'] === 'reference') {
                MarketplaceReferenceSet::query()->updateOrCreate(['marketplace' => 'mercado_livre', 'code' => $record['code']], ['name' => $record['name'], 'payload' => $record['payload'], 'synced_at' => now()]);
            } else {
                $importer->handle('mercado_livre', $record['category'], $record['attributes']);
                MarketplaceCategory::query()->where('marketplace', 'mercado_livre')->where('external_id', $record['category']['id'])->update(['technical_specs' => $record['technical_specs']]);
            }
        }

        return $count;
    }

    /** @param resource $stream
     * @param  array<string, mixed>  $record
     */
    private function write($stream, array $record): void
    {
        $line = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
        if (strlen($line) > 16 * 1024 * 1024 || gzwrite($stream, $line) !== strlen($line)) {
            throw new RuntimeException('Falha ao escrever um registro do snapshot.');
        }
    }

    /** @return Generator<int, array<string, mixed>> */
    private function records(string $path): Generator
    {
        $stream = gzopen($path, 'rb');
        if ($stream === false) {
            throw new RuntimeException('Não foi possível abrir o snapshot.');
        }
        try {
            while (($line = gzgets($stream, 16 * 1024 * 1024 + 2)) !== false) {
                if (strlen($line) > 16 * 1024 * 1024) {
                    throw new RuntimeException('Registro de snapshot excede o limite de tamanho.');
                }
                $data = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
                if (! is_array($data)) {
                    throw new RuntimeException('Registro de snapshot inválido.');
                }
                $record = [];
                foreach ($data as $key => $value) {
                    if (! is_string($key)) {
                        throw new RuntimeException('Registro de snapshot inválido.');
                    }
                    $record[$key] = $value;
                }
                yield $record;
            }
        } finally {
            gzclose($stream);
        }
    }

    /** @param array<string, mixed> $record */
    private function validateRecord(array $record): void
    {
        if (($record['type'] ?? null) === 'reference' && is_string($record['code'] ?? null) && is_string($record['name'] ?? null) && is_array($record['payload'] ?? null)) {
            return;
        }
        $category = $record['category'] ?? null;
        if (($record['type'] ?? null) !== 'category' || ! is_array($category) || ! is_string($category['id'] ?? null) || ! preg_match('/^MLB[0-9]+$/', $category['id']) || ! is_string($category['name'] ?? null) || ! is_array($category['children_categories'] ?? null) || ! is_array($record['attributes'] ?? null) || (! is_array($record['technical_specs'] ?? null) && ($record['technical_specs'] ?? null) !== null)) {
            throw new RuntimeException('Registro de categoria inválido no snapshot.');
        }
        foreach ($record['attributes'] as $attribute) {
            if (! is_array($attribute) || ! is_string($attribute['id'] ?? null) || ! is_string($attribute['name'] ?? null) || ! is_array($attribute['values'] ?? [])) {
                throw new RuntimeException('Registro de atributo inválido no snapshot.');
            }
            foreach ($attribute['values'] ?? [] as $value) {
                if (! is_array($value) || ! is_string($value['name'] ?? null) || ! isset($value['id'])) {
                    throw new RuntimeException('Registro de valor inválido no snapshot.');
                }
            }
        }
    }
}
