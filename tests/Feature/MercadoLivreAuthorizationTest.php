<?php

use App\Enums\TenantRole;
use App\Models\MarketplaceConnection;
use App\Models\User;
use App\Services\Marketplaces\MercadoLivreAccessToken;
use App\Services\Marketplaces\MercadoLivreAuthorization;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['marketplaces.mercado_livre.client_id' => '123456', 'marketplaces.mercado_livre.client_secret' => 'app-secret', 'marketplaces.mercado_livre.redirect_uri' => 'https://roxcommerce.com.br/integrations/mercado-livre/callback']);
    config(['inertia.ssr.enabled' => false]);
    Http::preventStrayRequests();
});

function mercadoLivreCallbackQuery(User $user): array
{
    $url = app(MercadoLivreAuthorization::class)->start($user, $user->currentTenant);
    parse_str(parse_url($url, PHP_URL_QUERY), $query);

    return $query;
}

function fakeMercadoLivreGrant(): void
{
    Http::fake([
        'https://api.mercadolibre.com/oauth/token' => Http::response(['access_token' => 'account-token', 'refresh_token' => 'account-refresh', 'expires_in' => 21600, 'user_id' => 12345, 'scope' => 'read write offline_access']),
        'https://api.mercadolibre.com/users/me' => Http::response(['id' => 12345, 'nickname' => 'Seven']),
    ]);
}

test('a tenant administrator can authorize a marketplace with state and PKCE', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('integrations.mercado-livre.connect', $user->currentTenant))->assertRedirect();

    $url = $response->headers->get('Location');
    expect(parse_url($url, PHP_URL_HOST))->toBe('auth.mercadolivre.com.br');
    parse_str(parse_url($url, PHP_URL_QUERY), $query);
    expect($query)->toMatchArray(['client_id' => '123456', 'response_type' => 'code', 'code_challenge_method' => 'S256', 'redirect_uri' => config('marketplaces.mercado_livre.redirect_uri')]);
    expect($query['state'])->toHaveLength(64);
    expect($query)->not->toHaveKey('client_secret');
    Http::assertNothingSent();
});

test('authorized tokens are encrypted and never included in integration page props', function () {
    $user = User::factory()->create();
    $query = mercadoLivreCallbackQuery($user);
    fakeMercadoLivreGrant();

    $this->actingAs($user)->get(route('integrations.mercado-livre.callback', ['code' => 'one-use-code', 'state' => $query['state']]))->assertRedirect(route('integrations.index', $user->currentTenant));

    $connection = MarketplaceConnection::query()->sole();
    expect($connection->access_token)->toBe('account-token');
    expect($connection->getRawOriginal('access_token'))->not->toBe('account-token');
    expect($connection->getRawOriginal('refresh_token'))->not->toBe('account-refresh');
    expect($connection->toArray())->not->toHaveKeys(['access_token', 'refresh_token']);
    $this->assertDatabaseHas('marketplace_connections', ['tenant_id' => $user->current_tenant_id, 'external_user_id' => '12345', 'status' => 'connected']);
    $this->get(route('integrations.index', $user->currentTenant))->assertOk()->assertInertia(fn (Assert $page) => $page->component('integrations/index')->where('connection.nickname', 'Seven')->missing('connection.access_token')->missing('connection.refresh_token'));
    Http::assertSent(fn ($request) => $request->url() === 'https://api.mercadolibre.com/oauth/token' && $request['grant_type'] === 'authorization_code' && $request['code'] === 'one-use-code' && isset($request['code_verifier']));
});

test('OAuth state cannot be replayed or consumed by a different user', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $query = mercadoLivreCallbackQuery($user);
    fakeMercadoLivreGrant();
    $callback = route('integrations.mercado-livre.callback', ['code' => 'one-use-code', 'state' => $query['state']]);

    $this->actingAs($other)->get($callback)->assertRedirect(route('integrations.index', $other->currentTenant));
    $this->assertDatabaseCount('marketplace_connections', 0);
    Http::assertNothingSent();
    $this->actingAs($user)->get($callback)->assertRedirect();
    $this->get($callback)->assertRedirect();

    $this->assertDatabaseCount('marketplace_connections', 1);
    Http::assertSentCount(2);
});

test('expired and denied authorizations never exchange credentials', function () {
    $user = User::factory()->create();
    $query = mercadoLivreCallbackQuery($user);
    $this->actingAs($user)->get(route('integrations.mercado-livre.callback', ['state' => $query['state'], 'error' => 'access_denied']))->assertRedirect();
    $expired = mercadoLivreCallbackQuery($user);
    $this->travel(11)->minutes();

    $this->get(route('integrations.mercado-livre.callback', ['state' => $expired['state'], 'code' => 'expired']))->assertRedirect();

    $this->assertDatabaseCount('marketplace_connections', 0);
    Http::assertNothingSent();
});

test('member permissions are checked again when OAuth returns', function () {
    $user = User::factory()->create();
    $query = mercadoLivreCallbackQuery($user);
    $user->currentTenant->members()->updateExistingPivot($user->id, ['role' => TenantRole::Member->value]);

    $this->actingAs($user)->get(route('integrations.mercado-livre.callback', ['state' => $query['state'], 'code' => 'valid-code']))->assertForbidden();
    $this->post(route('integrations.mercado-livre.connect', $user->currentTenant))->assertForbidden();

    Http::assertNothingSent();
});

test('a marketplace account already linked to another tenant cannot be taken over', function () {
    MarketplaceConnection::factory()->create(['external_user_id' => '12345']);
    $user = User::factory()->create();
    $query = mercadoLivreCallbackQuery($user);
    fakeMercadoLivreGrant();

    $this->actingAs($user)->get(route('integrations.mercado-livre.callback', ['state' => $query['state'], 'code' => 'valid-code']))->assertRedirect();

    $this->assertDatabaseCount('marketplace_connections', 1);
    $this->assertDatabaseMissing('marketplace_connections', ['tenant_id' => $user->current_tenant_id]);
});

test('expired tokens are renewed with the account refresh token and saved encrypted', function () {
    $connection = MarketplaceConnection::factory()->create(['expires_at' => now()->subMinute()]);
    Http::fake(['https://api.mercadolibre.com/oauth/token' => Http::response(['access_token' => 'new-token', 'refresh_token' => 'rotated-refresh', 'expires_in' => 21600, 'user_id' => (int) $connection->external_user_id])]);

    expect(app(MercadoLivreAccessToken::class)->token($connection->id))->toBe('new-token');
    expect(app(MercadoLivreAccessToken::class)->token($connection->id))->toBe('new-token');

    expect($connection->fresh()->refresh_token)->toBe('rotated-refresh');
    expect($connection->fresh()->getRawOriginal('access_token'))->not->toBe('new-token');
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request['grant_type'] === 'refresh_token' && $request['refresh_token'] === 'test-refresh');
});

test('a rejected refresh marks the account as requiring authorization again', function () {
    $connection = MarketplaceConnection::factory()->create(['expires_at' => now()->subMinute()]);
    Http::fake(['https://api.mercadolibre.com/oauth/token' => Http::response(['error' => 'invalid_grant'], 400)]);

    expect(fn () => app(MercadoLivreAccessToken::class)->token($connection->id))->toThrow(ValidationException::class);

    $this->assertDatabaseHas('marketplace_connections', ['id' => $connection->id, 'status' => 'reauthorization_required']);
});

test('disconnecting clears local tokens and respects tenant isolation', function () {
    $user = User::factory()->create();
    $connection = MarketplaceConnection::factory()->for($user->currentTenant)->create();
    $other = MarketplaceConnection::factory()->create();
    $this->actingAs($user)->delete(route('integrations.destroy', [$user->currentTenant, $other]))->assertNotFound();

    $this->delete(route('integrations.destroy', [$user->currentTenant, $connection]))->assertRedirect();

    $this->assertDatabaseHas('marketplace_connections', ['id' => $connection->id, 'status' => 'disconnected', 'access_token' => null, 'refresh_token' => null]);
    Http::assertNothingSent();
});

test('local OAuth completion stores tenant tokens in the database and removes the temporary callback from env', function () {
    Storage::fake('local');
    $directory = Storage::disk('local')->path('oauth-env');
    File::ensureDirectoryExists($directory);
    File::put($directory.'/.env', "APP_NAME=RoxCommerce\nMERCADO_LIVRE_CLIENT_SECRET=preserved-secret\nMERCADO_LIVRE_OAUTH_CALLBACK_URL=temporary\n");
    app()->useEnvironmentPath($directory);
    $user = User::factory()->create();
    $url = app(MercadoLivreAuthorization::class)->start($user, $user->currentTenant, 'cli');
    parse_str(parse_url($url, PHP_URL_QUERY), $query);
    config(['marketplaces.mercado_livre.oauth_callback_url' => config('marketplaces.mercado_livre.redirect_uri').'?'.http_build_query(['state' => $query['state'], 'code' => 'one-use-code'])]);
    fakeMercadoLivreGrant();

    $this->artisan('marketplaces:oauth-complete', ['--reference' => true])->assertSuccessful();

    $connection = MarketplaceConnection::query()->sole();
    expect($connection->access_token)->toBe('account-token');
    $contents = File::get($directory.'/.env');
    expect($contents)->toContain('MERCADO_LIVRE_CLIENT_SECRET=preserved-secret')->toContain('MERCADO_LIVRE_REFERENCE_CONNECTION_ID="'.$connection->id.'"')->toContain('MERCADO_LIVRE_OAUTH_CALLBACK_URL=""')->not->toContain('account-token')->not->toContain('account-refresh')->not->toContain('one-use-code');
});

test('the web callback cannot consume a state generated for local command setup', function () {
    $user = User::factory()->create();
    $url = app(MercadoLivreAuthorization::class)->start($user, $user->currentTenant, 'cli');
    parse_str(parse_url($url, PHP_URL_QUERY), $query);

    $this->actingAs($user)->get(route('integrations.mercado-livre.callback', ['state' => $query['state'], 'code' => 'one-use-code']))->assertRedirect();

    $this->assertDatabaseCount('marketplace_connections', 0);
    Http::assertNothingSent();
});
