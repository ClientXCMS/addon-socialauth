<?php

/*
 * This file is part of the CLIENTXCMS project.
 * This file is the property of the CLIENTXCMS association. Any unauthorized use, reproduction, or download is prohibited.
 * For more information, please consult our support: clientxcms.com/client/support.
 * Year: 2026
 */
use App\Models\Account\Customer;
use GuzzleHttp\Psr7\Response;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

require_once __DIR__.'/Fixtures/LoadsSocialAuth.php';

class GithubAddressTest extends TestCase
{
    use LoadsSocialAuth;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableProvider('github');
    }

    public function test_the_authorization_asks_for_the_addresses(): void
    {
        parse_str(parse_url($this->get('/auth/github')->headers->get('Location'), PHP_URL_QUERY), $query);

        $this->assertSame('user:email', $query['scope']);
    }

    public function test_the_primary_verified_address_is_used(): void
    {
        $this->comeBackFromGithub($this->json200([
            ['email' => 'old@example.com', 'primary' => false, 'verified' => true],
            ['email' => self::EMAIL, 'primary' => true, 'verified' => true],
        ]))->assertRedirect(route('socialauth.finish'));

        $this->get(route('socialauth.finish'))->assertSee(self::EMAIL)->assertDontSee('old@example.com');
        $this->assertSame('/user/emails', $this->providerAnswers->getLastRequest()->getUri()->getPath());
    }

    public function test_an_address_that_github_has_not_verified_is_never_used(): void
    {
        $this->comeBackFromGithub($this->json200([['email' => self::EMAIL, 'primary' => true, 'verified' => false]]), self::EMAIL)
            ->assertRedirect(route('register'))
            ->assertSessionHas('error', __('socialauth::messages.email_missing'));
    }

    public function test_a_linked_customer_signs_in_even_if_the_addresses_are_not_readable(): void
    {
        $customer = Customer::factory()->create();
        $customer->attachMetadata('signup_social', true);
        $customer->attachMetadata('social_github', '583231');

        $this->comeBackFromGithub(new Response(403, ['Content-Type' => 'application/json'], '{"message":"Forbidden"}'))
            ->assertRedirect(route('front.client.index'));
        $this->assertAuthenticatedAs($customer, 'web');
    }

    private function comeBackFromGithub(Response $addresses, ?string $profileEmail = null): TestResponse
    {
        $this->providerAnswers->append(
            $this->json200(['access_token' => 'access', 'token_type' => 'bearer', 'scope' => 'user:email']),
            $this->json200(['id' => 583231, 'login' => 'ada', 'name' => null, 'email' => $profileEmail]),
            $addresses,
        );

        return $this->withSession(['oauth2state' => 'state', 'oauth2pkceCode' => null])
            ->get(route('socialauth.callback', ['github', 'code' => 'code', 'state' => 'state']));
    }
}
