<?php

namespace App\Services\Marketplaces;

use App\Models\MarketplaceConnection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class MercadoLivreAccessToken
{
    public function token(?int $connectionId): string
    {
        if ($connectionId === null) {
            $reference = config('marketplaces.reference_connection_id');
            $connectionId = is_numeric($reference) ? (int) $reference : null;
        }
        if ($connectionId === null) {
            throw ValidationException::withMessages(['connection' => 'Selecione uma conta conectada do Mercado Livre para importar os domínios.']);
        }

        $tenantId = MarketplaceConnection::query()->where('marketplace', 'mercado_livre')->whereHas('tenant')->findOrFail($connectionId)->tenant_id;

        return Cache::lock('ml-tenant-token:'.$tenantId, 25)->block(3, function () use ($connectionId): string {
            $connection = MarketplaceConnection::query()->where('marketplace', 'mercado_livre')->where('status', 'connected')->findOrFail($connectionId);
            if ($connection->expires_at?->isAfter(now()->addMinute()) && filled($connection->access_token)) {
                return $connection->access_token;
            }
            $response = Http::asForm()->acceptJson()->connectTimeout(3)->timeout(10)->post('https://api.mercadolibre.com/oauth/token', [
                'grant_type' => 'refresh_token', 'client_id' => config('marketplaces.mercado_livre.client_id'),
                'client_secret' => config('marketplaces.mercado_livre.client_secret'), 'refresh_token' => $connection->refresh_token,
            ]);
            if (! $response->successful()) {
                if (in_array($response->status(), [400, 401, 403], true)) {
                    $connection->update(['status' => 'reauthorization_required']);
                }
                throw ValidationException::withMessages(['connection' => 'Não foi possível renovar o acesso ao Mercado Livre. Conecte a conta novamente.']);
            }
            $tokens = $response->json();
            MercadoLivreAuthorization::validateTokens($tokens);
            if ((string) $tokens['user_id'] !== $connection->external_user_id) {
                throw ValidationException::withMessages(['connection' => 'A renovação não corresponde à conta conectada.']);
            }
            $connection->update(['access_token' => $tokens['access_token'], 'refresh_token' => $tokens['refresh_token'], 'expires_at' => now()->addSeconds($tokens['expires_in'])]);

            return $tokens['access_token'];
        });
    }
}
