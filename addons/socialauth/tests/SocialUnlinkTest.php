<?php

/*
 * This file is part of the CLIENTXCMS project.
 * This file is the property of the CLIENTXCMS association. Any unauthorized use, reproduction, or download is prohibited.
 * For more information, please consult our support: clientxcms.com/client/support.
 * Year: 2026
 */
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Account\Customer;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

require_once __DIR__.'/Fixtures/LoadsSocialAuth.php';

class SocialUnlinkTest extends TestCase
{
    use LoadsSocialAuth;

    private const URL = '/auth/discord/unlink';

    public function test_opening_the_address_shows_a_form_and_keeps_the_link(): void
    {
        $customer = $this->linkedCustomer();

        $this->get(self::URL)->assertOk()
            ->assertSee('method="POST"', false)
            ->assertSee(__('socialauth::messages.unlink', ['provider' => 'Discord']));

        $this->assertArrayHasKey('social_discord', $this->socialMetadata($customer));
    }

    public function test_the_form_needs_its_token(): void
    {
        $customer = $this->linkedCustomer();
        $this->app->instance(VerifyCsrfToken::class, new class($this->app, $this->app['encrypter']) extends VerifyCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });

        $this->withSession(['_token' => 'form-token'])->post(self::URL, ['current_password' => 'ValidPassword123']);
        $this->assertArrayHasKey('social_discord', $this->socialMetadata($customer));

        $this->withSession(['_token' => 'form-token'])->post(self::URL, ['_token' => 'form-token', 'current_password' => 'ValidPassword123'])
            ->assertRedirect(route('front.profile.index'))
            ->assertSessionHas('success', __('socialauth::messages.unlinked'));
        $this->assertSame(['signup_social' => '1'], $this->socialMetadata($customer));
    }

    public function test_the_last_social_sign_in_is_kept_until_the_customer_proves_a_password(): void
    {
        $customer = $this->linkedCustomer();

        $this->get(self::URL)->assertSee(__('socialauth::messages.unlink_password'));
        $this->from(self::URL)->post(self::URL)->assertRedirect(self::URL)->assertSessionHasErrors('current_password');
        $this->from(self::URL)->post(self::URL, ['current_password' => 'wrong'])->assertRedirect(self::URL)->assertSessionHasErrors('current_password');

        $this->assertArrayHasKey('social_discord', $this->socialMetadata($customer));
    }

    public function test_a_customer_with_another_social_sign_in_needs_no_password(): void
    {
        $customer = $this->linkedCustomer();
        $this->enableProvider('google');
        $customer->attachMetadata('social_google', 'google-id');

        $this->get(self::URL)->assertOk()->assertDontSee(__('socialauth::messages.unlink_password'));
        $this->post(self::URL)->assertRedirect(route('front.profile.index'))->assertSessionHasNoErrors();

        $this->assertSame(['signup_social' => '1', 'social_google' => 'google-id'], $this->socialMetadata($customer));
    }

    private function linkedCustomer(): Customer
    {
        $customer = Customer::factory()->create(['password' => Hash::make('ValidPassword123')]);
        $customer->attachMetadata('signup_social', true);
        $customer->attachMetadata('social_discord', self::PROVIDER_ID);
        $customer->attachMetadata('social_discord_email', self::EMAIL);
        $customer->attachMetadata('social_discord_refresh_token', 'stored');
        $this->actingAs($customer, 'web');

        return $customer;
    }
}
