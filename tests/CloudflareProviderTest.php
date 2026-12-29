<?php

namespace ElliotPutt\SocialiteCloudflare\Tests;

use ElliotPutt\SocialiteCloudflare\Account;
use ElliotPutt\SocialiteCloudflare\CloudflareProvider;
use ElliotPutt\SocialiteCloudflare\Scope;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Laravel\Socialite\Two\InvalidStateException;

class CloudflareProviderTest extends TestCase
{
    public function test_the_driver_is_registered(): void
    {
        $this->assertInstanceOf(CloudflareProvider::class, $this->provider());
    }

    public function test_the_redirect_uses_state_and_s256_pkce(): void
    {
        $url = $this->provider()->redirect()->getTargetUrl();
        parse_str(parse_url($url, PHP_URL_QUERY), $query);

        $this->assertStringStartsWith('https://dash.cloudflare.com/oauth2/auth?', $url);
        $this->assertSame('client-id', $query['client_id']);
        $this->assertSame('code', $query['response_type']);
        $this->assertSame('https://app.test/auth/cloudflare/callback', $query['redirect_uri']);
        $this->assertSame('offline_access user-details.read account-settings.read', $query['scope']);
        $this->assertSame(session('state'), $query['state']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertSame(
            rtrim(strtr(base64_encode(hash('sha256', session('code_verifier'), true)), '+/', '-_'), '='),
            $query['code_challenge'],
        );
    }

    public function test_scopes_accept_enums_and_strings_and_merge_with_the_defaults(): void
    {
        $provider = $this->provider()->scopes([...Scope::workerContainers(), 'ai.read', Scope::AiRead]);

        $this->assertSame(
            ['offline_access', 'user-details.read', 'account-settings.read', 'workers-scripts.write', 'containers.write', 'ai.read'],
            $provider->getScopes(),
        );
        $this->assertSame(['ai.write'], $provider->setScopes(Scope::AiWrite)->getScopes());
    }

    public function test_the_callback_exchanges_the_code_and_maps_the_user(): void
    {
        session(['state' => 'the-state', 'code_verifier' => 'the-verifier']);

        $provider = $this->fakeResponses(
            $this->provider(['code' => 'the-code', 'state' => 'the-state']),
            ['access_token' => 'access', 'refresh_token' => 'refresh', 'expires_in' => 3600, 'scope' => 'offline_access user-details.read'],
            ['success' => true, 'result' => ['id' => 'user-id', 'email' => 'jane@example.com', 'first_name' => 'Jane', 'last_name' => 'Doe']],
        );

        $user = $provider->user();

        $this->assertSame('user-id', $user->getId());
        $this->assertSame('Jane Doe', $user->getName());
        $this->assertSame('jane@example.com', $user->getEmail());
        $this->assertSame('access', $user->token);
        $this->assertSame('refresh', $user->refreshToken);
        $this->assertSame(3600, $user->expiresIn);
        $this->assertSame(['offline_access', 'user-details.read'], $user->approvedScopes);

        $this->assertSame('https://dash.cloudflare.com/oauth2/token', (string) $this->history[0]['request']->getUri());
        $this->assertEquals([
            'grant_type' => 'authorization_code',
            'client_id' => 'client-id',
            'client_secret' => 'client-secret',
            'code' => 'the-code',
            'redirect_uri' => 'https://app.test/auth/cloudflare/callback',
            'code_verifier' => 'the-verifier',
        ], $this->sentForm(0));
        $this->assertSame('https://api.cloudflare.com/client/v4/user', (string) $this->history[1]['request']->getUri());
        $this->assertSame('Bearer access', $this->history[1]['request']->getHeaderLine('Authorization'));
    }

    public function test_a_user_without_a_name_maps_to_null(): void
    {
        $provider = $this->fakeResponses(
            $this->provider(),
            ['result' => ['id' => 'user-id', 'email' => 'jane@example.com', 'first_name' => null, 'last_name' => null]],
        );

        $this->assertNull($provider->userFromToken('access')->getName());
    }

    public function test_a_state_mismatch_is_rejected(): void
    {
        session(['state' => 'expected']);

        $this->expectException(InvalidStateException::class);

        $this->provider(['code' => 'the-code', 'state' => 'forged'])->user();
    }

    public function test_it_refreshes_a_token(): void
    {
        $provider = $this->fakeResponses(
            $this->provider(),
            ['access_token' => 'new-access', 'refresh_token' => 'new-refresh', 'expires_in' => 3600, 'scope' => 'offline_access ai.read'],
        );

        $token = $provider->refreshToken('old-refresh');

        $this->assertSame('new-access', $token->token);
        $this->assertSame('new-refresh', $token->refreshToken);
        $this->assertSame(['offline_access', 'ai.read'], $token->approvedScopes);
        $this->assertEquals([
            'grant_type' => 'refresh_token',
            'refresh_token' => 'old-refresh',
            'client_id' => 'client-id',
            'client_secret' => 'client-secret',
        ], $this->sentForm(0));
    }

    public function test_it_revokes_a_token(): void
    {
        $provider = $this->fakeResponses($this->provider(), []);

        $provider->revokeToken('refresh');

        $this->assertSame('POST', $this->history[0]['request']->getMethod());
        $this->assertSame('https://dash.cloudflare.com/oauth2/revoke', (string) $this->history[0]['request']->getUri());
        $this->assertSame(
            ['token' => 'refresh', 'client_id' => 'client-id', 'client_secret' => 'client-secret'],
            $this->sentForm(0),
        );
    }

    public function test_it_lists_accounts_across_pages(): void
    {
        $provider = $this->fakeResponses(
            $this->provider(),
            ['result' => [['id' => 'a', 'name' => 'First', 'type' => 'standard']], 'result_info' => ['total_count' => 2]],
            ['result' => [['id' => 'b', 'name' => 'Second']], 'result_info' => ['total_count' => 2]],
        );

        $accounts = $provider->accounts('access');

        $this->assertEquals([new Account('a', 'First', 'standard'), new Account('b', 'Second')], $accounts->all());
        $this->assertSame('page=2&per_page=50', $this->history[1]['request']->getUri()->getQuery());
        $this->assertSame('Bearer access', $this->history[1]['request']->getHeaderLine('Authorization'));
    }

    public function test_an_empty_account_list_stops_after_one_request(): void
    {
        $provider = $this->fakeResponses($this->provider(), ['result' => [], 'result_info' => ['total_count' => 0]]);

        $this->assertTrue($provider->accounts('access')->isEmpty());
        $this->assertCount(1, $this->history);
    }

    public function test_api_errors_are_thrown(): void
    {
        $provider = $this->provider()->setHttpClient(new Client([
            'handler' => HandlerStack::create(new MockHandler([new Response(403)])),
        ]));

        $this->expectException(ClientException::class);

        $provider->accounts('access');
    }
}
