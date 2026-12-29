<?php

namespace ElliotPutt\SocialiteCloudflare\Tests;

use ElliotPutt\SocialiteCloudflare\CloudflareProvider;
use ElliotPutt\SocialiteCloudflare\CloudflareServiceProvider;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\SocialiteServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /**
     * @var array<int, array<string, mixed>>
     */
    protected array $history = [];

    protected function getPackageProviders($app): array
    {
        return [SocialiteServiceProvider::class, CloudflareServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('services.cloudflare', [
            'client_id' => 'client-id',
            'client_secret' => 'client-secret',
            'redirect' => 'https://app.test/auth/cloudflare/callback',
        ]);
    }

    /**
     * @param  array<string, string>  $query
     */
    protected function provider(array $query = []): CloudflareProvider
    {
        $request = Request::create('https://app.test/auth/cloudflare/callback', 'GET', $query);
        $request->setLaravelSession($this->app['session.store']);
        $this->app->instance('request', $request);
        Socialite::forgetDrivers();

        return Socialite::driver('cloudflare');
    }

    protected function fakeResponses(CloudflareProvider $provider, array ...$bodies): CloudflareProvider
    {
        $stack = HandlerStack::create(new MockHandler(array_map(
            fn (array $body): Response => new Response(200, ['Content-Type' => 'application/json'], json_encode($body)),
            $bodies,
        )));
        $this->history = [];
        $stack->push(Middleware::history($this->history));

        return $provider->setHttpClient(new Client(['handler' => $stack]));
    }

    /**
     * @return array<string, string>
     */
    protected function sentForm(int $index): array
    {
        parse_str((string) $this->history[$index]['request']->getBody(), $form);

        return $form;
    }
}
