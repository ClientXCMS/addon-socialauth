<?php

/*
 * This file is part of the CLIENTXCMS project.
 * This file is the property of the CLIENTXCMS association. Any unauthorized use, reproduction, or download is prohibited.
 * For more information, please consult our support: clientxcms.com/client/support.
 * Year: 2024
 */

namespace App\Addons\SocialAuth\Models;

use App\Addons\SocialAuth\Providers\Discord\DiscordSocialAuthProvider;
use App\Addons\SocialAuth\Providers\FaceBook\FaceBookSocialAuthProvider;
use App\Addons\SocialAuth\Providers\Github\GithubSocialAuthProvider;
use App\Addons\SocialAuth\Providers\Google\GoogleSocialAuthProvider;
use App\Addons\SocialAuth\Providers\ClientXCMS\ClientXCMSSocialAuthProvider;
use App\Addons\SocialAuth\Providers\Twitch\TwitchSocialAuthProvider;
use App\Addons\SocialAuth\Providers\Microsoft\MicrosoftSocialAuthProvider;
use App\Addons\SocialAuth\Providers\Minecraft\MinecraftSocialAuthProvider;
use App\Addons\SocialAuth\Providers\SocialAuthProviderInterface;
use App\Casts\EncryptCast;
use App\Models\Account\Customer;
use App\Models\Metadata;
use GuzzleHttp\Client;
use Illuminate\Database\Eloquent\Model;

/**
 * 
 *
 * @property int $id
 * @property string $name
 * @property int $enabled
 * @property $client_id
 * @property $client_secret
 * @property string|null $redirect_url
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProviderEntity newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProviderEntity newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProviderEntity query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProviderEntity whereClientId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProviderEntity whereClientSecret($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProviderEntity whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProviderEntity whereEnabled($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProviderEntity whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProviderEntity whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProviderEntity whereRedirectUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ProviderEntity whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class ProviderEntity extends Model
{
    protected $table = 'social_auth_providers';

    protected $fillable = [
        'name',
        'enabled',
        'client_id',
        'client_secret',
        'redirect_url',
    ];

    protected $attributes = [
        'enabled' => true,
    ];

    protected $casts = [
        'client_id' => EncryptCast::class,
        'client_secret' => EncryptCast::class,
    ];

    public static function getProviders()
    {
        return [
            new GoogleSocialAuthProvider(),
            new DiscordSocialAuthProvider(),
            new GithubSocialAuthProvider(),
            new FaceBookSocialAuthProvider(),
            new ClientXCMSSocialAuthProvider(),
            new TwitchSocialAuthProvider(),
            new MicrosoftSocialAuthProvider(),
            new MinecraftSocialAuthProvider()
        ];
    }

    public function provider(): ?SocialAuthProviderInterface
    {
        $provider = collect($this->getProviders())->first(function (SocialAuthProviderInterface $provider) {
            return $provider->name() === $this->name;
        });
        if ($provider) {
            $class = get_class($provider);

            return new $class(['clientId' => $this->client_id, 'clientSecret' => $this->client_secret, 'redirectUri' => $this->callbackUrl()], ['httpClient' => app(Client::class)]);
        }

        return null;
    }

    /**
     * The address the provider sends the customer back to: always the callback of this shop. A stored address is
     * kept as long as it is that callback (another scheme, a trailing slash, the address of the site behind a proxy
     * or on its own domain keep working); any other one is ignored.
     */
    public function callbackUrl(): string
    {
        $own = route('socialauth.callback', $this->name);
        $stored = $this->redirect_url;

        return is_string($stored) && self::isOwnCallback($stored, $this->name) ? $stored : $own;
    }

    public static function isOwnCallback(string $url, string $name): bool
    {
        $url = trim($url);
        $parts = parse_url($url);
        if ($parts === false || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || str_contains($url, '#') || str_contains($url, '?')) {
            return false;
        }
        $expected = rtrim((string) parse_url(route('socialauth.callback', $name), PHP_URL_PATH), '/');
        if (rtrim($parts['path'] ?? '', '/') !== $expected) {
            return false;
        }
        $hosts = array_filter([
            self::authority(parse_url((string) config('app.url')) ?: []),
            self::authority(parse_url(route('socialauth.callback', $name)) ?: []),
        ]);

        return in_array(self::authority($parts), $hosts, true);
    }

    private static function authority(array $parts): ?string
    {
        if (empty($parts['host'])) {
            return null;
        }
        $scheme = strtolower($parts['scheme'] ?? '');
        $port = $parts['port'] ?? null;
        if (($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443)) {
            $port = null;
        }

        return strtolower($parts['host']).($port ? ':'.$port : '');
    }

    public function isSynced(): bool
    {
        if (auth('web')->guest()) {
            return false;
        }
        /** @var Customer $user */
        $user = auth('web')->user();

        return $user->getMetadata('social_'.$this->name) != null;
    }

    public static function linkedCustomers(string $name)
    {
        return Metadata::where('key', 'social_'.$name)->count();
    }
}
