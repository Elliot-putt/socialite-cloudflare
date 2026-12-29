# Cloudflare provider for Laravel Socialite

Sign users in with Cloudflare and get tokens to call the Cloudflare API on their behalf, using Cloudflare's [self-managed OAuth clients](https://developers.cloudflare.com/fundamentals/oauth/).

Requires PHP 8.2+, Laravel 12 or 13 and Socialite 5.

This is an unofficial package and is not affiliated with Cloudflare.

## Install

```bash
composer require elliot-putt/socialite-cloudflare
```

The service provider is auto-discovered and registers the `cloudflare` driver.

## Create the OAuth client

You need the Super Administrator, Administrator or OAuth Client Write role on the Cloudflare account that will own the client.

1. Log in to the [Cloudflare dashboard](https://dash.cloudflare.com) and select your account.
2. Go to **Manage Account** > **OAuth clients** and select **Create client**.
3. Fill in:
   - **Client name**: the name users see on the consent screen.
   - **Response type**: `code`.
   - **Grant type**: Authorization Code **and** Refresh Token. Without Refresh Token, the `offline_access` scope this package requests by default is not available to the client.
   - **Token authentication method**: `client_secret_post`. This package sends the secret in the request body.
   - **Redirect URLs**: the exact callback URL of your app, for example `https://your-app.example/auth/cloudflare/callback`.
4. Select **Continue** and choose the scopes (see [Scopes](#scopes)). Every scope your app requests must be selected here. Leave a scope **Required** unless your app works without it.
5. Select **Create client** and copy the **Client ID** and **Client Secret**. The secret is shown once.

A new client is **private**: only members of the account that owns it can authorise it. To let any Cloudflare user authorise it, add a logo and client URL, verify the client URL's domain with the DNS TXT record Cloudflare gives you, then choose **Change Visibility**. This cannot be undone.

## Configure

`config/services.php`:

```php
'cloudflare' => [
    'client_id' => env('CLOUDFLARE_CLIENT_ID'),
    'client_secret' => env('CLOUDFLARE_CLIENT_SECRET'),
    'redirect' => env('CLOUDFLARE_REDIRECT_URI'),
],
```

`.env`:

```dotenv
CLOUDFLARE_CLIENT_ID=
CLOUDFLARE_CLIENT_SECRET=
CLOUDFLARE_REDIRECT_URI=https://your-app.example/auth/cloudflare/callback
```

## Use

```php
use ElliotPutt\SocialiteCloudflare\Scope;
use Laravel\Socialite\Facades\Socialite;

Route::get('/auth/cloudflare/redirect', fn () => Socialite::driver('cloudflare')
    ->scopes([...Scope::workerContainers(), ...Scope::workersAi()])
    ->redirect());

Route::get('/auth/cloudflare/callback', function () {
    $user = Socialite::driver('cloudflare')->user();

    $user->getId();
    $user->getName();
    $user->getEmail();
    $user->token;
    $user->refreshToken;
    $user->expiresIn;
    $user->approvedScopes;

    $accounts = Socialite::driver('cloudflare')->accounts($user->token);
});
```

`accounts()` returns a collection of `Account` objects with `id`, `name` and `type`. Users choose which accounts to grant on the consent screen.

Optional scopes can be declined, so check `$user->approvedScopes` before relying on one.

PKCE (`S256`) is always on. It keeps the code verifier in the session, so `stateless()` without a session is not supported.

The `/user` response does not say whether the email address is verified. Do not link a Cloudflare sign-in to an existing local account by email address alone.

### Refresh

```php
$token = Socialite::driver('cloudflare')->refreshToken($refreshToken);

$token->token;
$token->refreshToken;
$token->expiresIn;
```

Always store the returned refresh token in place of the old one, and do not refresh the same token from two processes at once.

### Revoke

```php
Socialite::driver('cloudflare')->revokeToken($refreshToken);
```

Users can also revoke access themselves from their Cloudflare profile under **Access Management**.

Store tokens encrypted, for example with Laravel's `encrypted` cast.

## Scopes

The default scopes are `offline_access`, `user-details.read` and `account-settings.read`. `scopes()` adds to them and `setScopes()` replaces them. Both accept `Scope` cases or any scope ID string.

| Enum case | Scope ID | Dashboard permission | Used for |
| --- | --- | --- | --- |
| `OfflineAccess` | `offline_access` | Added by the Refresh Token grant type | Refresh tokens |
| `UserDetailsRead` | `user-details.read` | User Details Read | `user()` |
| `AccountSettingsRead` | `account-settings.read` | Account Settings Read | `accounts()` |
| `WorkersEdit` | `workers-scripts.edit` | Workers: Edit | Deploying Workers and Durable Objects |
| `WorkersScriptsWrite` | `workers-scripts.write` | Workers Scripts Write | The older name for script access |
| `ContainersWrite` | `containers.write` | Containers Write | Container applications and the Cloudflare image registry |
| `AiRead` | `ai.read` | Workers AI Read | Running Workers AI models |
| `AiWrite` | `ai.write` | Workers AI Write | Workers AI REST API |

`Scope::workerContainers()` and `Scope::workersAi()` return the matching groups. Other resources your Worker binds (KV, R2, D1, Queues, routes) need their own scopes.

To list every scope Cloudflare supports, call [List OAuth scopes](https://developers.cloudflare.com/api/resources/iam/subresources/oauth_scopes/methods/list/) with an API token:

```bash
curl https://api.cloudflare.com/client/v4/oauth/scopes -H "Authorization: Bearer $API_TOKEN"
```

## Test

```bash
composer install
composer test
composer lint
```

## License

MIT
