<?php

namespace App\Http\Controllers;

use App\Models\MarketplaceConnection;
use App\Models\Tenant;
use App\Services\Marketplaces\MercadoLivreAuthorization;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class MarketplaceConnectionController extends Controller
{
    public function index(Request $request, Tenant $currentTenant, MercadoLivreAuthorization $authorization): Response
    {
        Gate::authorize('viewAny', [MarketplaceConnection::class, $currentTenant]);

        return Inertia::render('integrations/index', [
            'connection' => $currentTenant->connections()->where('marketplace', 'mercado_livre')->first()?->only(['id', 'nickname', 'external_user_id', 'status', 'connected_at']),
            'canManage' => $request->user()->can('create', [MarketplaceConnection::class, $currentTenant]),
            'configured' => $authorization->configured(),
        ]);
    }

    public function connect(Request $request, Tenant $currentTenant, MercadoLivreAuthorization $authorization): HttpResponse
    {
        return Inertia::location($authorization->start($request->user(), $currentTenant));
    }

    public function callback(Request $request, MercadoLivreAuthorization $authorization): RedirectResponse
    {
        try {
            $data = $request->validate(['state' => ['required', 'string', 'size:64'], 'code' => ['nullable', 'string', 'max:2048'], 'error' => ['nullable', 'string', 'max:100']]);
            $connection = $authorization->complete($data['state'], $data['code'] ?? null, $request->user(), denied: filled($data['error'] ?? null));
        } catch (ValidationException|ConnectionException $exception) {
            $message = $exception instanceof ValidationException ? collect($exception->errors())->flatten()->first() : 'Não foi possível comunicar com o Mercado Livre. Tente conectar novamente.';
            Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

            return $request->user()->currentTenant ? to_route('integrations.index', $request->user()->currentTenant) : to_route('home');
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Conta do Mercado Livre conectada.']);

        return to_route('integrations.index', $connection->tenant);
    }

    public function destroy(Tenant $currentTenant, MarketplaceConnection $connection): RedirectResponse
    {
        Gate::authorize('delete', $connection);
        Cache::lock('ml-tenant-token:'.$connection->tenant_id, 25)->block(3, function () use ($connection): void {
            $connection->update(['access_token' => null, 'refresh_token' => null, 'expires_at' => null, 'status' => 'disconnected']);
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Conta desconectada do RoxCommerce.']);

        return to_route('integrations.index', $currentTenant);
    }
}
