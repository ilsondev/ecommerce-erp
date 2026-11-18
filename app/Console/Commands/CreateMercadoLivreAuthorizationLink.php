<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Marketplaces\MercadoLivreAuthorization;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class CreateMercadoLivreAuthorizationLink extends Command
{
    protected $signature = 'marketplaces:oauth-link {tenant : Tenant slug} {--user= : Email of the administrator authorizing the connection}';

    protected $description = 'Generate a short-lived OAuth link for local Mercado Livre setup';

    public function handle(MercadoLivreAuthorization $authorization): int
    {
        $tenant = Tenant::query()->where('slug', $this->argument('tenant'))->firstOrFail();
        $user = $this->option('user') ? User::query()->where('email', $this->option('user'))->firstOrFail() : $tenant->owner();
        if (! $user instanceof User) {
            $this->components->error('Selecione um administrador com --user=email.');

            return self::FAILURE;
        }
        try {
            $url = $authorization->start($user, $tenant, 'cli');
        } catch (ValidationException $exception) {
            $this->components->error(collect($exception->errors())->flatten()->first());

            return self::FAILURE;
        }
        $this->line($url);
        $this->components->info('Autorize em até 10 minutos. Copie a URL completa de retorno para MERCADO_LIVRE_OAUTH_CALLBACK_URL no .env e execute marketplaces:oauth-complete.');

        return self::SUCCESS;
    }
}
