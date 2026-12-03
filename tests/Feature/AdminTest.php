<?php

declare(strict_types=1);

namespace Ctrlweb\SitePortrait\Tests\Feature;

use Ctrlweb\SitePortrait\Admin\AdminAccess;
use Ctrlweb\SitePortrait\Admin\AdminDecision;
use Ctrlweb\SitePortrait\Admin\AdminIntegration;
use Ctrlweb\SitePortrait\Errors\ErrorsAuthorization;
use Ctrlweb\SitePortrait\Errors\ErrorsExtension;
use Ctrlweb\SitePortrait\Models\Pairing;
use Ctrlweb\SitePortrait\Pairing\HostResolver;
use Ctrlweb\SitePortrait\Pairing\PairingManager;
use Ctrlweb\SitePortrait\Pairing\ServiceClient;
use Ctrlweb\SitePortrait\Protocol\Crypto;
use Ctrlweb\SitePortrait\Tests\Concerns\ActsAsService;
use Ctrlweb\SitePortrait\Tests\TestCase;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;

/**
 * Administration page: access, connection from the browser (back to the
 * page after the approval), shared data, error counters, disconnection.
 */
final class AdminTest extends TestCase
{
    use ActsAsService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpService();
        $this->app->instance(HostResolver::class, new class extends HostResolver
        {
            public function resolve(string $host): array
            {
                return ['93.184.215.14'];
            }
        });
    }

    private function fakeService(): void
    {
        Http::fake([
            'https://service.example/.well-known/site-portrait' => Http::response(DiscoveryDocument::make($this->serviceKey['public'])),
            'https://service.example/site-portrait/token' => fn (ClientRequest $request) => Http::response([
                'pairing_id' => 'pairing-123',
                'scopes' => json_decode($request->body(), true)['scopes'],
                'jwks' => ['keys' => [Crypto::publicJwk($this->serviceKey['public'])]],
            ]),
            'https://service.example/site-portrait/revoke' => Http::response(['revoked' => true]),
        ]);
    }

    private function admin(): GenericUser
    {
        Gate::define(AdminAccess::ABILITY, fn ($user) => $user->id === 1);

        return new GenericUser(['id' => 1, 'name' => 'Admin']);
    }

    public function test_nobody_without_the_ability_or_a_back_office(): void
    {
        $this->get('/site-portrait')->assertForbidden();
        $this->actingAs(new GenericUser(['id' => 1]))->get('/site-portrait')->assertForbidden();
    }

    public function test_the_ability_decides_when_defined(): void
    {
        $this->admin();

        // Not signed in, and no login route: 403.
        $this->get('/site-portrait')->assertForbidden();

        $this->actingAs(new GenericUser(['id' => 2]))->get('/site-portrait')->assertForbidden();
        $this->actingAs(new GenericUser(['id' => 1]))->get('/site-portrait')
            ->assertOk()
            ->assertSee('Connect to a service')
            ->assertHeader('X-Robots-Tag', 'noindex');
    }

    public function test_a_back_office_lets_its_users_in_and_leads_back(): void
    {
        $user = new GenericUser(['id' => 5]);
        app(AdminAccess::class)->integrate(new class($user) implements AdminIntegration
        {
            public function __construct(private GenericUser $user) {}

            public function decide(Request $request): ?AdminDecision
            {
                return AdminDecision::allow($this->user, 'https://site.test/admin', 'Back office');
            }
        });

        $this->get('/site-portrait')->assertOk()->assertSee('Back to Back office')->assertSee('https://site.test/admin');
    }

    public function test_a_guest_of_a_back_office_is_sent_to_its_login(): void
    {
        app(AdminAccess::class)->integrate(new class implements AdminIntegration
        {
            public function decide(Request $request): ?AdminDecision
            {
                return AdminDecision::guest('https://site.test/admin/login');
            }
        });

        $this->get('/site-portrait')->assertRedirect('https://site.test/admin/login');
    }

    public function test_connection_from_the_page_comes_back_to_it_with_the_error_counters(): void
    {
        $this->fakeService();
        $this->actingAs($this->admin());
        $this->app['config']->set('site-portrait.admin.service_url', 'https://service.example');

        // The address is pre-filled; the discovery shows the service and the requested scopes.
        $this->get('/site-portrait')->assertSee('value="https://service.example"', false);
        $this->get('/site-portrait?service=https://service.example')
            ->assertOk()
            ->assertSee('Example Hosting')
            ->assertSee('Also send the error counts to Example Hosting')
            ->assertSee('value="laravel" checked', false)
            ->assertDontSee('value="packages" checked', false);

        $response = $this->post('/site-portrait/connect', [
            'service' => 'https://service.example',
            'scopes' => ['laravel', 'server'],
            'share_errors' => '1',
        ]);
        $response->assertStatus(303);
        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://service.example/site-portrait/authorize?', $location);

        $pending = Pairing::query()->where('status', Pairing::PENDING)->firstOrFail();
        $this->assertSame('https://site.test/site-portrait', $pending->return_url);
        $this->assertTrue($pending->errors_requested);

        // While waiting: the page says so and can cancel.
        $this->get('/site-portrait')->assertSee('Connection in progress');

        // The service sends the browser back to the callback, which goes back to the page.
        parse_str((string) parse_url($location, PHP_URL_QUERY), $params);
        $this->get($params['redirect_uri'].'&code=abc&state='.rawurlencode($params['state']))
            ->assertRedirect('https://site.test/site-portrait?site_portrait=connected');

        $pairing = Pairing::query()->active()->firstOrFail();
        $this->assertSame(['laravel', 'server'], $pairing->scopes);
        $this->assertNotNull($pairing->errors_enabled_at);
        $this->assertSame(['https://service.example'], ErrorsExtension::allowedOrigins());
        $this->assertNotNull(Cache::get('illuminate:queue:restart'), 'the queue workers restart to count too');

        $this->get('/site-portrait?site_portrait=connected')
            ->assertOk()
            ->assertSee('Connected. The service will confirm the connection within a minute.')
            ->assertSee('Waiting for the service')
            ->assertSee('htpasswd');
    }

    public function test_coming_back_after_a_refusal_or_a_failure(): void
    {
        $this->fakeService();
        $this->actingAs($this->admin());

        $location = (string) $this->post('/site-portrait/connect', ['service' => 'https://service.example', 'scopes' => ['server']])->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $params);
        $this->get($params['redirect_uri'].'&error=access_denied&state='.rawurlencode($params['state']))
            ->assertRedirect('https://site.test/site-portrait?site_portrait=denied&reason=access_denied');
        $this->assertSame(0, Pairing::query()->count());

        $location = (string) $this->post('/site-portrait/connect', ['service' => 'https://service.example', 'scopes' => ['server']])->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $params);
        $this->get($params['redirect_uri'].'&code=abc&state=wrong')
            ->assertRedirect('https://site.test/site-portrait?site_portrait=failed&reason=state_mismatch');

        $this->get('/site-portrait?site_portrait=failed&reason=state_mismatch')->assertSee('The connection request expired');
        $this->get('/site-portrait?site_portrait=failed&reason=<script>')->assertSee('Something went wrong')->assertDontSee('<script>', false);
    }

    public function test_discovery_errors_are_explained(): void
    {
        Http::fake(['*' => Http::response('Not found', 404)]);
        $this->actingAs($this->admin());

        $this->get('/site-portrait?service=http://service.example')->assertOk()->assertSee('it must be a public HTTPS address');
        $this->post('/site-portrait/connect', ['service' => 'https://service.example', 'scopes' => ['server']])
            ->assertRedirect('/site-portrait?service=https%3A%2F%2Fservice.example');
    }

    public function test_cancel_the_authorization_in_progress(): void
    {
        $this->fakeService();
        $this->actingAs($this->admin());
        $this->post('/site-portrait/connect', ['service' => 'https://service.example', 'scopes' => ['server']]);

        $this->post('/site-portrait/cancel')->assertRedirect('/site-portrait');
        $this->assertSame(0, Pairing::query()->count());
        $this->get('/site-portrait')->assertSee('The connection in progress was cancelled.')->assertSee('Connect to a service');
    }

    public function test_connected_page_changes_scopes_errors_and_disconnects(): void
    {
        $this->fakeService();
        $this->actingAs($this->admin());
        $this->createPairing(['laravel', 'server']);

        $this->get('/site-portrait')
            ->assertOk()
            ->assertSee('Connected to Example service')
            ->assertSee('value="server" checked', false)
            ->assertDontSee('value="database" checked', false);

        $this->post('/site-portrait/scopes', ['scopes' => ['server', 'database']])->assertRedirect('/site-portrait');
        $this->assertSame(['server', 'database'], Pairing::query()->active()->firstOrFail()->scopes);
        $this->post('/site-portrait/scopes', ['scopes' => []])->assertRedirect('/site-portrait');
        $this->assertSame(['server', 'database'], Pairing::query()->active()->firstOrFail()->scopes);

        // Error counters: on, then off. The shared state follows at once.
        $this->assertSame([], ErrorsExtension::allowedOrigins());
        $this->post('/site-portrait/errors', ['share_errors' => '1'])->assertRedirect('/site-portrait');
        $this->assertSame(['https://service.example'], ErrorsExtension::allowedOrigins());
        $this->get('/site-portrait')
            ->assertSee('The error counts are now sent to the service')
            ->assertSee('tick &quot;laravel&quot; in the shared data', false);

        $this->post('/site-portrait/errors', ['share_errors' => '0'])->assertRedirect('/site-portrait');
        $this->assertNull(Pairing::query()->active()->firstOrFail()->errors_enabled_at);
        $this->assertSame([], ErrorsExtension::allowedOrigins());

        // Disconnection: the service is notified, the authorization goes with the pairing.
        $this->post('/site-portrait/errors', ['share_errors' => '1']);
        $this->post('/site-portrait/disconnect')->assertRedirect('/site-portrait');
        $this->assertSame(0, Pairing::query()->count());
        $this->assertSame([], ErrorsExtension::allowedOrigins());
        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://service.example/site-portrait/revoke');
        $this->get('/site-portrait')->assertSee('Disconnected; the service was notified.');
    }

    public function test_environment_list_is_shown_and_not_editable(): void
    {
        $this->app['config']->set('site-portrait.errors.services', ['https://service.example']);
        $this->actingAs($this->admin());
        $this->createPairing();

        $this->get('/site-portrait')
            ->assertSee('Enabled by SITE_PORTRAIT_ERROR_SERVICES')
            ->assertDontSee(route('site-portrait.admin.errors'));
    }

    public function test_authorization_is_cached_and_survives_a_cache_clear(): void
    {
        $pairing = $this->createPairing();
        $pairing->forceFill(['errors_enabled_at' => now()])->save();

        Cache::forget(ErrorsAuthorization::CACHE_KEY);
        $this->assertSame(['https://service.example'], ErrorsAuthorization::origins());
        $this->assertSame(['https://service.example'], Cache::get(ErrorsAuthorization::CACHE_KEY));

        Cache::flush();
        $this->assertSame(['https://service.example'], ErrorsExtension::allowedOrigins());
    }

    public function test_actions_require_access(): void
    {
        $this->createPairing();
        Gate::define(AdminAccess::ABILITY, fn () => false);
        $this->actingAs(new GenericUser(['id' => 1]));

        $this->post('/site-portrait/disconnect')->assertForbidden();
        $this->post('/site-portrait/errors', ['share_errors' => '1'])->assertForbidden();
        $this->assertSame(1, Pairing::query()->active()->count());
    }

    public function test_page_follows_the_locale(): void
    {
        $this->app->setLocale('fr');
        $this->actingAs($this->admin());

        $this->get('/site-portrait')->assertSee('Se connecter à un service')->assertSee('Rechercher le service');
    }

    public function test_return_url_must_belong_to_the_application(): void
    {
        $this->fakeService();
        $this->expectException(\InvalidArgumentException::class);

        app(PairingManager::class)->begin(
            app(ServiceClient::class)->discover('https://service.example'),
            ['server'],
            'https://evil.example/steal',
        );
    }
}
