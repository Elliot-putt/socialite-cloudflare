<?php

namespace ElliotPutt\SocialiteCloudflare;

use BackedEnum;
use GuzzleHttp\RequestOptions;
use Illuminate\Support\Collection;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\ProviderInterface;
use Laravel\Socialite\Two\User;

class CloudflareProvider extends AbstractProvider implements ProviderInterface
{
    protected const AUTHORIZE_URL = 'https://dash.cloudflare.com/oauth2/auth';

    protected const TOKEN_URL = 'https://dash.cloudflare.com/oauth2/token';

    protected const REVOKE_URL = 'https://dash.cloudflare.com/oauth2/revoke';

    protected const API_URL = 'https://api.cloudflare.com/client/v4';

    protected $scopeSeparator = ' ';

    protected $usesPKCE = true;

    public function __construct(...$arguments)
    {
        parent::__construct(...$arguments);

        $this->setScopes(Scope::defaults());
    }

    /**
     * @param  array<int, string|Scope>|string|Scope  $scopes
     */
    public function scopes($scopes)
    {
        return parent::scopes($this->scopeValues($scopes));
    }

    /**
     * @param  array<int, string|Scope>|string|Scope  $scopes
     */
    public function setScopes($scopes)
    {
        return parent::setScopes($this->scopeValues($scopes));
    }

    /**
     * @return Collection<int, Account>
     */
    public function accounts(string $token): Collection
    {
        $accounts = new Collection;
        $page = 1;

        do {
            $body = $this->apiGet('/accounts', $token, ['page' => $page, 'per_page' => 50]);

            foreach ($body['result'] as $account) {
                $accounts->push(new Account($account['id'], $account['name'], $account['type'] ?? null));
            }

            $total = $body['result_info']['total_count'] ?? $accounts->count();
            $page++;
        } while ($body['result'] !== [] && $accounts->count() < $total);

        return $accounts;
    }

    public function revokeToken(string $token): void
    {
        $this->getHttpClient()->post(static::REVOKE_URL, [
            RequestOptions::HEADERS => ['Accept' => 'application/json'],
            RequestOptions::FORM_PARAMS => [
                'token' => $token,
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
            ],
        ]);
    }

    protected function getAuthUrl($state)
    {
        return $this->buildAuthUrlFromBase(static::AUTHORIZE_URL, $state);
    }

    protected function getTokenUrl()
    {
        return static::TOKEN_URL;
    }

    protected function getUserByToken($token)
    {
        return $this->apiGet('/user', $token)['result'];
    }

    protected function mapUserToObject(array $user)
    {
        $name = trim(($user['first_name'] ?? '').' '.($user['last_name'] ?? ''));

        return (new User)->setRaw($user)->map([
            'id' => $user['id'],
            'nickname' => null,
            'name' => $name === '' ? null : $name,
            'email' => $user['email'] ?? null,
            'avatar' => null,
        ]);
    }

    /**
     * @param  array<string, int>  $query
     * @return array<string, mixed>
     */
    private function apiGet(string $path, string $token, array $query = []): array
    {
        $response = $this->getHttpClient()->get(static::API_URL.$path, [
            RequestOptions::HEADERS => [
                'Accept' => 'application/json',
                'Authorization' => 'Bearer '.$token,
            ],
            RequestOptions::QUERY => $query,
        ]);

        return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<int, string|Scope>|string|Scope  $scopes
     * @return list<string>
     */
    private function scopeValues(array|string|Scope $scopes): array
    {
        return array_values(array_map(
            fn (string|Scope $scope): string => $scope instanceof BackedEnum ? $scope->value : $scope,
            is_array($scopes) ? $scopes : [$scopes],
        ));
    }
}
