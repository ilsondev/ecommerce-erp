<?php

namespace App\Services\Marketplaces;

use App\Models\MarketplaceConnection;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MercadoLivreAuthorization
{
    public function configured(): bool
    {
        return filled(config('marketplaces.mercado_livre.client_id')) && filled(config('marketplaces.mercado_livre.client_secret')) && filled(config('marketplaces.mercado_livre.redirect_uri'));
    }

    public function start(User $user, Tenant $tenant, string $transport = 'web'): string
    {
        Gate::forUser($user)->authorize('create', [MarketplaceConnection::class, $tenant]);
        if (! $this->configured()) {
            throw ValidationException::withMessages(['connection' => 'A conexão com o Mercado Livre ainda não foi configurada pelo administrador do RoxCommerce.']);
        }
        $state = Str::random(64);
        $verifier = Str::random(96);
        $redirect = config('marketplaces.mercado_livre.redirect_uri');
        Cache::put('ml-oauth:'.hash('sha256', $state), Crypt::encryptString(json_encode([
            'user_id' => $user->id, 'tenant_id' => $tenant->id, 'verifier' => $verifier, 'redirect_uri' => $redirect, 'transport' => $transport,
        ], JSON_THROW_ON_ERROR)), now()->addMinutes(10));

        return 'https://auth.mercadolivre.com.br/authorization?'.http_build_query([
            'response_type' => 'code', 'client_id' => config('marketplaces.mercado_livre.client_id'), 'redirect_uri' => $redirect,
            'state' => $state, 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function complete(string $state, ?string $code, ?User $user, string $transport = 'web', bool $denied = false): MarketplaceConnection
    {
        if (strlen($state) !== 64) {
            throw ValidationException::withMessages(['connection' => 'Autorização inválida ou expirada. Inicie a conexão novamente.']);
        }

        return Cache::lock('ml-oauth-lock:'.hash('sha256', $state), 30)->block(3, function () use ($state, $code, $user, $transport, $denied): MarketplaceConnection {
            $key = 'ml-oauth:'.hash('sha256', $state);
            $encrypted = Cache::get($key);
            $context = is_string($encrypted) ? json_decode(Crypt::decryptString($encrypted), true, flags: JSON_THROW_ON_ERROR) : null;
            if (! is_array($context) || $context['transport'] !== $transport || ($transport === 'web' && $context['user_id'] !== $user?->id)) {
                throw ValidationException::withMessages(['connection' => 'Autorização inválida ou expirada. Inicie a conexão novamente.']);
            }
            $tenant = Tenant::query()->where('id', $context['tenant_id'])->firstOrFail();
            $owner = $user ?? User::query()->findOrFail($context['user_id']);
            Gate::forUser($owner)->authorize('create', [MarketplaceConnection::class, $tenant]);
            Cache::forget($key);
            if ($denied || blank($code)) {
                throw ValidationException::withMessages(['connection' => 'A autorização foi cancelada. Você pode conectar a conta novamente.']);
            }
            $response = Http::asForm()->acceptJson()->connectTimeout(3)->timeout(10)->post('https://api.mercadolibre.com/oauth/token', [
                'grant_type' => 'authorization_code', 'client_id' => config('marketplaces.mercado_livre.client_id'),
                'client_secret' => config('marketplaces.mercado_livre.client_secret'), 'code' => $code,
                'redirect_uri' => $context['redirect_uri'], 'code_verifier' => $context['verifier'],
            ]);
            if (! $response->successful()) {
                throw ValidationException::withMessages(['connection' => 'O Mercado Livre não concluiu a autorização. Confira a configuração do aplicativo e conecte novamente.']);
            }
            $tokens = $response->json();
            self::validateTokens($tokens);
            $profile = Http::acceptJson()->withToken($tokens['access_token'])->connectTimeout(3)->timeout(8)->get('https://api.mercadolibre.com/users/me');
            if (! $profile->successful() || (string) $profile->json('id') !== (string) $tokens['user_id']) {
                throw ValidationException::withMessages(['connection' => 'Não foi possível confirmar a conta autorizada no Mercado Livre.']);
            }

            return Cache::lock('ml-tenant-token:'.$tenant->id, 25)->block(3, fn (): MarketplaceConnection => DB::transaction(function () use ($tenant, $tokens, $profile): MarketplaceConnection {
                Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
                $alreadyConnected = MarketplaceConnection::query()->where('marketplace', 'mercado_livre')->where('external_user_id', (string) $tokens['user_id'])->lockForUpdate()->first();
                if ($alreadyConnected && $alreadyConnected->tenant_id !== $tenant->id) {
                    throw ValidationException::withMessages(['connection' => 'Esta conta do Mercado Livre já está vinculada a outro tenant.']);
                }

                return $tenant->connections()->updateOrCreate(['marketplace' => 'mercado_livre'], [
                    'external_user_id' => (string) $tokens['user_id'], 'nickname' => $profile->json('nickname'),
                    'access_token' => $tokens['access_token'], 'refresh_token' => $tokens['refresh_token'], 'expires_at' => now()->addSeconds($tokens['expires_in']),
                    'scope' => $tokens['scope'] ?? null, 'status' => 'connected', 'connected_at' => now(),
                ]);
            }, 3));
        });
    }

    public static function validateTokens(mixed $tokens): void
    {
        if (! is_array($tokens) || ! is_string($tokens['access_token'] ?? null) || blank($tokens['access_token']) || ! is_string($tokens['refresh_token'] ?? null) || blank($tokens['refresh_token']) || ! is_int($tokens['expires_in'] ?? null) || $tokens['expires_in'] <= 0 || ! isset($tokens['user_id']) || ! ctype_digit((string) $tokens['user_id'])) {
            throw ValidationException::withMessages(['connection' => 'O Mercado Livre retornou credenciais incompletas. Verifique a permissão offline_access do aplicativo e autorize novamente.']);
        }
    }
}
