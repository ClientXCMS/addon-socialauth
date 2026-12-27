<?php

/*
 * This file is part of the CLIENTXCMS project.
 * This file is the property of the CLIENTXCMS association. Any unauthorized use, reproduction, or download is prohibited.
 * For more information, please consult our support: clientxcms.com/client/support.
 * Year: 2026
 */
use App\Models\Account\Customer;
use App\Models\Admin\Admin;
use App\Models\Metadata;
use Tests\TestCase;

require_once __DIR__.'/Fixtures/LoadsSocialAuth.php';

class PurgeRefreshTokensCommandTest extends TestCase
{
    use LoadsSocialAuth;

    private const COMMAND = 'socialauth:purge-refresh-tokens';

    private const KEPT = ['other_refresh_token', 'social_discord', 'social_discord_email', 'socialXdiscord_refresh_token'];

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->customer = Customer::factory()->create();
        foreach ([...self::KEPT, 'social_discord_refresh_token', 'social_google_refresh_token'] as $key) {
            $this->customer->attachMetadata($key, 'value');
        }
        Metadata::create(['model_type' => Admin::class, 'model_id' => $this->customer->id, 'key' => 'social_discord_refresh_token', 'value' => 'value']);
    }

    public function test_the_dry_run_counts_the_tokens_and_removes_nothing(): void
    {
        $before = Metadata::count();
        $this->artisan(self::COMMAND, ['--dry-run' => true])->expectsOutputToContain('2 stored refresh token(s)')->assertSuccessful();
        $this->assertSame($before, Metadata::count());
    }

    public function test_nothing_is_removed_without_confirmation(): void
    {
        $before = Metadata::count();
        $this->artisan(self::COMMAND)->expectsConfirmation('Remove 2 stored refresh token(s)? This cannot be undone.', 'no')->assertFailed();
        $this->assertSame($before, Metadata::count());
    }

    public function test_only_the_refresh_tokens_of_the_customers_are_removed(): void
    {
        $this->artisan(self::COMMAND)->expectsConfirmation('Remove 2 stored refresh token(s)? This cannot be undone.', 'yes')
            ->expectsOutputToContain('2 stored refresh token(s) removed')->assertSuccessful();

        $this->assertEqualsCanonicalizing(self::KEPT, Metadata::where('model_type', Customer::class)->where('model_id', $this->customer->id)->pluck('key')->all());
        $this->assertDatabaseHas('metadata', ['model_type' => Admin::class, 'key' => 'social_discord_refresh_token']);
        $this->artisan(self::COMMAND, ['--force' => true])->expectsOutputToContain('0 stored refresh token(s) removed')->assertSuccessful();
    }
}
