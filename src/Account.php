<?php

namespace ElliotPutt\SocialiteCloudflare;

final readonly class Account
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $type = null,
    ) {}
}
