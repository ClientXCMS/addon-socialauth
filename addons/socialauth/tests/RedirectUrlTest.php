<?php

/*
 * This file is part of the CLIENTXCMS project.
 * This file is the property of the CLIENTXCMS association. Any unauthorized use, reproduction, or download is prohibited.
 * For more information, please consult our support: clientxcms.com/client/support.
 * Year: 2026
 */
use App\Addons\SocialAuth\Models\ProviderEntity;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

require_once __DIR__.'/Fixtures/LoadsSocialAuth.php';

class RedirectUrlTest extends TestCase
{
    use LoadsSocialAuth;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLoadsSocialAuth();
    }

    private function save(string $url, array $permissions = ['admin.manage_personalization'])
    {
        return $this->performAdminAction('POST', '/admin/settings/extensions/socialauth/discord', [
            'client_id' => 'new-id', 'client_secret' => 'new-secret', 'redirect_url' => $url,
        ], $permissions);
    }

    private function shopCallback(string $path = '/auth/discord/callback', ?string $base = null): string
    {
        return ($base ?? rtrim(config('app.url'), '/')).$path;
    }

    public static function foreignAddresses(): array
    {
        return [
            'another host' => ['https://attacker.example/auth/discord/callback'],
            'another path' => ['https://attacker.example/'],
            'another path on this shop' => ['@APP@/auth/google/callback'],
            'host prefix' => ['@APP@.attacker.example/auth/discord/callback'],
            'credentials' => ['https://user:pass@attacker.example/auth/discord/callback'],
            'query' => ['@APP@/auth/discord/callback?next=https://attacker.example'],
            'fragment' => ['@APP@/auth/discord/callback#https://attacker.example'],
            'userinfo trick' => ['https://@APP_HOST@@attacker.example/auth/discord/callback'],
            'scheme' => ['javascript://@APP_HOST@/auth/discord/callback'],
        ];
    }

    private function expand(string $url): string
    {
        $host = parse_url(config('app.url'), PHP_URL_HOST);

        return str_replace(['@APP_HOST@', '@APP@'], [$host, rtrim(config('app.url'), '/')], $url);
    }

    #[DataProvider('foreignAddresses')]
    public function test_the_redirect_url_cannot_be_another_address_than_the_callback_of_the_shop(string $url): void
    {
        $url = $this->expand($url);

        $this->save($url)->assertInvalid('redirect_url');

        $entity = ProviderEntity::where('name', 'discord')->first();
        $this->assertNotSame($url, $entity->redirect_url);
        $this->assertSame('id', $entity->client_id, 'nothing is saved when the address is refused');
    }

    public function test_the_callback_of_the_shop_is_saved_with_or_without_a_trailing_slash_and_whatever_the_scheme(): void
    {
        foreach (['/auth/discord/callback', '/auth/discord/callback/'] as $path) {
            foreach (['http', 'https'] as $scheme) {
                $url = preg_replace('#^https?#', $scheme, $this->shopCallback($path));
                $this->save($url)->assertValid();
                $this->assertSame($url, ProviderEntity::where('name', 'discord')->value('redirect_url'));
                $this->assertSame($url, ProviderEntity::where('name', 'discord')->first()->callbackUrl(), 'a correct stored address is kept as it is');
            }
        }
        $this->assertSame('new-id', ProviderEntity::where('name', 'discord')->first()->client_id);
    }

    public function test_a_stored_foreign_address_is_never_sent_to_the_provider(): void
    {
        ProviderEntity::where('name', 'discord')->update(['redirect_url' => 'https://attacker.example/auth/discord/callback']);

        $entity = ProviderEntity::where('name', 'discord')->first();

        $this->assertSame(route('socialauth.callback', 'discord'), $entity->callbackUrl());
        $this->assertStringContainsString('redirect_uri='.rawurlencode(route('socialauth.callback', 'discord')), $entity->provider()->getAuthorizationUrl());
        $this->assertStringNotContainsString('attacker', $entity->provider()->getAuthorizationUrl());
    }

    public function test_a_missing_address_falls_back_to_the_callback_of_the_shop(): void
    {
        ProviderEntity::where('name', 'discord')->update(['redirect_url' => null]);

        $this->assertSame(route('socialauth.callback', 'discord'), ProviderEntity::where('name', 'discord')->first()->callbackUrl());
    }

    public function test_the_form_is_still_refused_without_the_permission(): void
    {
        $this->save($this->shopCallback(), ['admin.manage_invoices'])->assertForbidden();
    }
}
