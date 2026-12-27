<?php

/*
 * This file is part of the CLIENTXCMS project.
 * This file is the property of the CLIENTXCMS association. Any unauthorized use, reproduction, or download is prohibited.
 * For more information, please consult our support: clientxcms.com/client/support.
 * Year: 2026
 */

use App\Addons\SocialAuth\Models\ProviderEntity;
use App\Models\Admin\Permission;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

require_once __DIR__.'/Fixtures/LoadsSocialAuth.php';

class SocialAuthSettingsTest extends TestCase
{
    use LoadsSocialAuth;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Http::preventStrayRequests();
        $this->discord()->update(['client_secret' => 'saved-secret']);
        $this->actingAs($this->createAdminWithPermissions([Permission::MANAGE_PERSONALIZATION]), 'admin');
    }

    public function test_the_page_says_that_a_secret_is_saved_without_writing_it(): void
    {
        $page = $this->get($this->page())->assertOk()->assertSee(__('admin.secret.saved'))->assertDontSee('saved-secret')->getContent();

        $this->assertStringContainsString(' value=""', $this->secretField($page));

        $this->discord()->update(['client_secret' => null]);
        $this->get($this->page())->assertOk()->assertDontSee(__('admin.secret.saved'));
    }

    public function test_an_empty_secret_keeps_the_saved_one_and_a_new_one_replaces_it(): void
    {
        $this->save(['client_id' => 'new-id', 'client_secret' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['new-id', 'saved-secret'], [$this->discord()->client_id, $this->discord()->client_secret]);

        $this->save(['client_secret' => 'new-secret'])->assertSessionHasNoErrors();
        $this->assertSame('new-secret', $this->discord()->client_secret);
    }

    public function test_a_secret_is_required_when_none_is_saved(): void
    {
        $this->discord()->update(['client_secret' => null]);

        $this->save(['client_secret' => ''])->assertSessionHasErrors('client_secret');
    }

    public function test_a_refused_form_asks_for_the_secret_again(): void
    {
        // The field stays out of the session whatever the version of the core.
        (fn () => $this->dontFlash = ['password'])->call(app(ExceptionHandler::class));

        $this->save(['client_id' => 'typed-id', 'client_secret' => 'typed-secret', 'redirect_url' => 'not an address'])->assertSessionHasErrors('redirect_url');

        $this->assertStringNotContainsString('-secret', json_encode(session()->all()));
        $page = $this->get($this->page())->assertOk()->assertSee('typed-id')->assertDontSee('typed-secret')->getContent();
        $this->assertStringContainsString(' value=""', $this->secretField($page));
        $this->assertSame('saved-secret', $this->discord()->client_secret);
    }

    private function discord(): ProviderEntity
    {
        return ProviderEntity::where('name', 'discord')->sole();
    }

    private function page(): string
    {
        return route('admin.socialauth.show', $this->discord());
    }

    private function save(array $changes): TestResponse
    {
        return $this->from($this->page())->post($this->page(), $changes + ['client_id' => 'id', 'redirect_url' => 'https://example.com/auth/discord/callback']);
    }

    private function secretField(string $page): string
    {
        $this->assertSame(1, preg_match('/<input[^>]*name="client_secret"[^>]*>/', $page, $match));

        return $match[0];
    }
}
