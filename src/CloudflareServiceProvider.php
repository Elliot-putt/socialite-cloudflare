<?php

namespace ElliotPutt\SocialiteCloudflare;

use Illuminate\Support\ServiceProvider;
use Laravel\Socialite\Contracts\Factory;

class CloudflareServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->callAfterResolving(Factory::class, function (Factory $socialite): void {
            $socialite->extend('cloudflare', fn () => $socialite->buildProvider(
                CloudflareProvider::class,
                config('services.cloudflare', []),
            ));
        });
    }
}
