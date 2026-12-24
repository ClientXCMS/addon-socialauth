<?php

/*
 * This file is part of the CLIENTXCMS project.
 * This file is the property of the CLIENTXCMS association. Any unauthorized use, reproduction, or download is prohibited.
 * For more information, please consult our support: clientxcms.com/client/support.
 * Year: 2026
 */

use App\Mail\Auth\ConfirmRegistrationEmail;
use App\Mail\Auth\RegistrationAttemptEmail;
use App\Models\Account\Customer;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

require_once __DIR__.'/Fixtures/LoadsSocialAuth.php';

class SocialSignupTest extends TestCase
{
    use LoadsSocialAuth;

    public function test_the_sign_up_ends_with_the_link_sent_to_the_address_of_the_provider(): void
    {
        $this->comeBackFromProvider()->assertRedirect(route('socialauth.finish'));
        $this->get(route('socialauth.finish'))->assertOk()->assertSee(self::EMAIL);

        $this->finish()->assertRedirect(route('login'))->assertSessionHas('success', __('auth.register.success_check_email'));
        $this->assertGuest('web');
        $this->assertDatabaseMissing('customers', ['email' => self::EMAIL]);

        $this->confirmRegistration(self::EMAIL)->assertSessionHas('success', __('auth.register.confirm_done'));
        $customer = Customer::where('email', self::EMAIL)->sole();
        $this->assertTrue($customer->hasVerifiedEmail());
        $this->assertSame(['signup_social' => '1', 'social_discord' => self::PROVIDER_ID, 'social_discord_email' => self::EMAIL], $this->socialMetadata($customer));

        $this->comeBackFromProvider()->assertRedirect(route('front.client.index'));
        $this->assertAuthenticatedAs($customer, 'web');
    }

    public function test_the_form_only_provides_the_profile_of_the_customer(): void
    {
        $this->comeBackFromProvider();
        $this->finish([
            'email' => 'someone.else@example.com',
            'refresh_token' => 'typed-token',
            'provider_id' => '42',
            'password' => 'TypedPassword123',
            'password_confirmation' => 'TypedPassword123',
        ])->assertSessionHasNoErrors();
        $this->confirmRegistration(self::EMAIL);

        $this->assertDatabaseMissing('customers', ['email' => 'someone.else@example.com']);
        $this->assertDatabaseMissing('metadata', ['value' => 'typed-token']);
        $customer = Customer::where('email', self::EMAIL)->sole();
        $this->assertSame(self::PROVIDER_ID, $this->socialMetadata($customer)['social_discord']);
        $this->assertFalse(Hash::check('TypedPassword123', $customer->password));
    }

    public function test_the_profile_follows_the_rules_of_the_sign_up_form(): void
    {
        setting()->set(['register_toslink' => 'https://example.com/terms']);
        $this->comeBackFromProvider();

        $this->finish(['zipcode' => 'nowhere', 'firstname' => '<b>Ada</b>'])
            ->assertRedirect(route('socialauth.finish'))
            ->assertSessionHasErrors(['zipcode', 'firstname', 'accept_tos']);
        Notification::assertNothingSent();

        $this->finish(['accept_tos' => 'on'])->assertSessionHasNoErrors()->assertRedirect(route('login'));
    }

    public function test_the_captcha_of_the_sign_up_covers_the_form(): void
    {
        $this->comeBackFromProvider();
        setting()->set(['captcha_driver' => 'cloudflare', 'captcha_site_key' => 'site', 'captcha_secret_key' => 'secret']);

        $this->get(route('socialauth.finish'))->assertOk()->assertSee('cf-turnstile', false);
        $this->finish()->assertRedirect(route('socialauth.finish'))->assertSessionHas('error');
        Notification::assertNothingSent();
    }

    public function test_no_account_is_created_while_the_sign_up_is_closed(): void
    {
        $this->comeBackFromProvider()->assertRedirect(route('socialauth.finish'));
        setting()->set(['allow_registration' => false]);

        $this->finish()->assertSessionHas('error', __('auth.register.error_registration_disabled'));
        $this->get(route('socialauth.finish'))->assertRedirect(route('login'));
        $this->comeBackFromProvider()->assertRedirect(route('login'))
            ->assertSessionHas('error', __('auth.register.error_registration_disabled'));

        $this->assertSame(0, Customer::count());
        Notification::assertNothingSent();
    }

    public function test_a_linked_customer_still_signs_in_while_the_sign_up_is_closed(): void
    {
        setting()->set(['allow_registration' => false]);
        $customer = Customer::factory()->create();
        $customer->attachMetadata('signup_social', true);
        $customer->attachMetadata('social_discord', self::PROVIDER_ID);

        $this->comeBackFromProvider()->assertRedirect(route('front.client.index'));
        $this->assertAuthenticatedAs($customer, 'web');
    }

    public static function addressStates(): array
    {
        return ['verified by the provider' => [true], 'not verified by the provider' => [false]];
    }

    #[DataProvider('addressStates')]
    public function test_the_answers_are_the_same_with_or_without_an_account(bool $verified): void
    {
        $free = $this->signUpAnswers($verified);
        Notification::assertSentOnDemandTimes(ConfirmRegistrationEmail::class, 1);

        $existing = Customer::factory()->create(['email' => self::EMAIL]);
        $this->flushSession();
        $taken = $this->signUpAnswers($verified);

        $this->assertSame($free, $taken);
        $this->assertGuest('web');
        $this->assertSame([], $this->socialMetadata($existing));
        Notification::assertSentTo($existing, RegistrationAttemptEmail::class);
        Notification::assertSentOnDemandTimes(ConfirmRegistrationEmail::class, 1);
    }

    public function test_only_the_account_of_the_social_sign_up_is_linked(): void
    {
        $this->comeBackFromProvider();
        $this->finish();
        $this->flushSession();
        Notification::fake();

        $this->post('/register', $this->profile() + ['email' => self::EMAIL, 'password' => 'ValidPassword123', 'password_confirmation' => 'ValidPassword123']);
        $this->confirmRegistration(self::EMAIL);

        $this->assertSame([], $this->socialMetadata(Customer::where('email', self::EMAIL)->sole()));
    }

    public function test_the_first_link_still_works_after_a_second_request(): void
    {
        $this->comeBackFromProvider();
        $this->finish();
        $tokens = collect();
        Notification::assertSentOnDemand(ConfirmRegistrationEmail::class, fn ($mail) => (bool) $tokens->push($mail->plainToken));

        $this->comeBackFromProvider();
        $this->finish();
        $this->post('/register/confirm/'.$tokens->first());

        $this->assertSame(self::PROVIDER_ID, $this->socialMetadata(Customer::where('email', self::EMAIL)->sole())['social_discord']);
    }

    public function test_a_provider_without_address_leads_to_the_sign_up_form(): void
    {
        $this->comeBackFromProvider(['email' => null])->assertRedirect(route('register'))
            ->assertSessionHas('error', __('socialauth::messages.email_missing'));
        $this->get(route('socialauth.finish'))->assertRedirect(route('login'));
    }

    public function test_a_signed_in_customer_links_the_account_without_keeping_the_provider_token(): void
    {
        $customer = Customer::factory()->create();
        $this->actingAs($customer, 'web');

        $this->comeBackFromProvider(['verified' => false])->assertRedirect(route('front.profile.index'))
            ->assertSessionHas('success', __('socialauth::messages.linked'));

        $this->assertSame(['signup_social' => '1', 'social_discord' => self::PROVIDER_ID, 'social_discord_email' => self::EMAIL], $this->socialMetadata($customer));
    }

    public function test_the_state_is_required_and_used_once(): void
    {
        $this->get(route('socialauth.callback', ['discord', 'code' => 'code', 'state' => 'unknown']))->assertForbidden();

        $this->comeBackFromProvider();
        $this->get(route('socialauth.callback', ['discord', 'code' => 'code', 'state' => 'state']))->assertForbidden();
    }

    private function signUpAnswers(bool $verified): array
    {
        $callback = $this->comeBackFromProvider(['verified' => $verified]);
        $answers = [$this->answer($callback)];
        $answers[] = $this->answer($this->get(route('socialauth.finish')));
        $answers[] = $this->answer($this->finish());

        return $answers;
    }

    private function answer(TestResponse $response): array
    {
        return [$response->getStatusCode(), $response->headers->get('Location'), session('info'), session('success'), session('error'), session('errors')?->all()];
    }

    private function finish(array $data = []): TestResponse
    {
        return $this->from(route('socialauth.finish'))->post(route('socialauth.finish'), $data + $this->profile());
    }

    private function profile(): array
    {
        return ['firstname' => 'Ada', 'lastname' => 'Lovelace', 'address' => '1 rue de la Paix', 'zipcode' => '59100', 'city' => 'Roubaix', 'region' => 'Nord', 'country' => 'FR', 'phone' => '0176010380'];
    }
}
