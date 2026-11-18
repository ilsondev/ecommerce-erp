<?php

namespace App\Console\Commands;

use App\Services\EnvironmentCredentials;
use App\Services\Marketplaces\MercadoLivreAuthorization;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Validation\ValidationException;

class CompleteMercadoLivreAuthorization extends Command
{
    protected $signature = 'marketplaces:oauth-complete {--reference : Use this connection for the global domain import}';

    protected $description = 'Exchange the local OAuth callback for encrypted tenant credentials';

    public function handle(MercadoLivreAuthorization $authorization, EnvironmentCredentials $environment): int
    {
        $url = config('marketplaces.mercado_livre.oauth_callback_url');
        $redirect = config('marketplaces.mercado_livre.redirect_uri');
        if (! is_string($url) || ! is_string($redirect) || strtok($url, '?') !== $redirect) {
            $this->components->error('Preencha MERCADO_LIVRE_OAUTH_CALLBACK_URL com a URL completa de retorno do Mercado Livre.');

            return self::FAILURE;
        }
        $queryString = parse_url($url, PHP_URL_QUERY);
        if (! is_string($queryString)) {
            $this->components->error('URL de retorno inválida.');

            return self::FAILURE;
        }
        parse_str($queryString, $query);
        $code = is_string($query['code'] ?? null) ? $query['code'] : null;
        if (! is_string($query['state'] ?? null) || (! is_string($query['code'] ?? null) && ! isset($query['error']))) {
            $this->components->error('A URL de retorno precisa conter state e code (ou error).');

            return self::FAILURE;
        }
        try {
            $connection = $authorization->complete($query['state'], $code, null, 'cli', isset($query['error']));
        } catch (ValidationException|ConnectionException $exception) {
            $this->components->error($exception instanceof ValidationException ? collect($exception->errors())->flatten()->first() : 'Não foi possível comunicar com o Mercado Livre. Gere um novo link e tente novamente.');

            return self::FAILURE;
        } finally {
            $environment->update(['MERCADO_LIVRE_OAUTH_CALLBACK_URL' => '']);
        }
        if ($this->option('reference')) {
            $environment->update(['MERCADO_LIVRE_REFERENCE_CONNECTION_ID' => (string) $connection->id]);
        }
        $this->components->info('Conta conectada. Tokens criptografados no banco. ID da conexão: '.$connection->id);
        $this->line('Para a carga: php artisan marketplaces:sync-taxonomy --connection='.$connection->id);

        return self::SUCCESS;
    }
}
