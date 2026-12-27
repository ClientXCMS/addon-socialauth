<?php

/*
 * This file is part of the CLIENTXCMS project.
 * This file is the property of the CLIENTXCMS association. Any unauthorized use, reproduction, or download is prohibited.
 * For more information, please consult our support: clientxcms.com/client/support.
 * Year: 2026
 */

use App\Addons\SocialAuth\Models\ProviderEntity;
use App\Addons\SocialAuth\SocialAuthServiceProvider;
use App\Extensions\ExtensionManager;
use App\Models\Account\Customer;
use App\Models\Metadata;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

trait LoadsSocialAuth
{
    use RefreshDatabase;

    private const EMAIL = 'ada@example.com';

    private const PROVIDER_ID = '123456789012345678';

    private const PROVIDER_TOKEN = 'provider-refresh-token';

    protected MockHandler $providerAnswers;

    // Loaded before the database is refreshed, so that the table of the addon is migrated with the others.
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        ExtensionManager::writeExtensionJson([
            'addons' => [[
                'uuid' => 'socialauth',
                'version' => '1.4',
                'type' => 'addon',
                'installed' => true,
                'enabled' => true,
                'api' => ['providers' => [['provider' => SocialAuthServiceProvider::class]]],
            ]],
        ]);
        $app['extension']->autoload($app);
        $app['migrator']->path(base_path('addons/socialauth/database/migrations'));
        $app['router']->getRoutes()->refreshNameLookups();

        return $app;
    }

    protected function beforeRefreshingDatabase(): void
    {
        RefreshDatabaseState::$migrated = RefreshDatabaseState::$migrated && Schema::hasTable('social_auth_providers');
    }

    protected function setUpLoadsSocialAuth(): void
    {
        $this->assertArrayHasKey(SocialAuthServiceProvider::class, app()->getLoadedProviders());
        Notification::fake();
        $this->providerAnswers = new MockHandler;
        $this->app->instance(Client::class, new Client(['handler' => HandlerStack::create($this->providerAnswers)]));
        $this->enableProvider('discord');
    }

    protected function enableProvider(string $name): void
    {
        ProviderEntity::create(['name' => $name, 'client_id' => 'id', 'client_secret' => 'secret', 'redirect_url' => 'https://example.com/auth/'.$name.'/callback']);
    }

    protected function comeBackFromProvider(array $user = []): TestResponse
    {
        $this->providerAnswers->reset();
        $this->providerAnswers->append(
            $this->json200(['access_token' => 'access', 'refresh_token' => self::PROVIDER_TOKEN, 'expires_in' => 3600]),
            $this->json200($user + ['id' => self::PROVIDER_ID, 'username' => 'ada', 'email' => self::EMAIL, 'verified' => true]),
        );

        return $this->withSession(['oauth2state' => 'state', 'oauth2pkceCode' => null])
            ->get(route('socialauth.callback', ['discord', 'code' => 'code', 'state' => 'state']));
    }

    protected function json200(array $body): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode($body));
    }

    protected function socialMetadata(Customer $customer): array
    {
        return Metadata::where('model_id', $customer->id)->where('key', 'like', '%social%')->orderBy('key')->pluck('value', 'key')->all();
    }
}
