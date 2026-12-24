<?php

/*
 * This file is part of the CLIENTXCMS project.
 * This file is the property of the CLIENTXCMS association. Any unauthorized use, reproduction, or download is prohibited.
 * For more information, please consult our support: clientxcms.com/client/support.
 * Year: 2026
 */

namespace App\Addons\SocialAuth\Services;

use App\Addons\SocialAuth\Models\ProviderEntity;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Models\Account\Customer;
use App\Models\Metadata;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;

class SocialAccountService
{
    private const SESSION_KEY = 'socialauth_signup';

    public function linkedCustomer(string $provider, string $id): ?Customer
    {
        return Customer::find($this->links($provider, $id)->value('model_id'));
    }

    public function isLinked(string $provider, string $id): bool
    {
        return $this->links($provider, $id)->exists();
    }

    public function link(Customer $customer, string $provider, string $id, string $email): void
    {
        $customer->attachMetadata('social_'.$provider, $id);
        $customer->attachMetadata('social_'.$provider.'_email', $email);
        if ($customer->getMetadata('signup_social') === null) {
            $customer->attachMetadata('signup_social', true);
        }
    }

    public function unlink(Customer $customer, string $provider): void
    {
        $customer->detachMetadatas(['social_'.$provider, 'social_'.$provider.'_email', 'social_'.$provider.'_refresh_token']);
    }

    // An account born from a social sign-up has a password that its owner has never seen.
    public function isLastSocialSignIn(Customer $customer, string $provider): bool
    {
        return ProviderEntity::where('enabled', true)->where('name', '!=', $provider)->pluck('name')
            ->doesntContain(fn (string $name) => $customer->getMetadata('social_'.$name) !== null);
    }

    public function signUpIsOpen(): bool
    {
        return setting('allow_registration', true) !== false;
    }

    public function remember(array $identity): void
    {
        Session::put(self::SESSION_KEY, $identity);
    }

    public function remembered(): ?array
    {
        return Session::get(self::SESSION_KEY);
    }

    // The core sign-up does the work: same rules, same answer, and the account exists once the link sent to the address is opened.
    public function signUp(Request $request, array $identity)
    {
        $password = $this->awaitLink($identity);
        $request->merge(['email' => $identity['email'], 'password' => $password, 'password_confirmation' => $password]);
        $response = app(RegisteredUserController::class)->store($request);
        if (! Session::has('errors') && ! Session::has('error')) {
            Session::forget(self::SESSION_KEY);
        }

        return $response;
    }

    // The generated password proves that the account comes from the social sign-up, not from another request for the same address.
    public function linkAfterSignUp(Registered $event): void
    {
        $customer = $event->user;
        if (! $customer instanceof Customer) {
            return;
        }
        $awaiting = $this->awaiting($customer->email);
        if ($awaiting === null || ! Hash::check($awaiting['password'], $customer->password)) {
            return;
        }
        Cache::forget($this->cacheKey($customer->email));
        if (! $this->isLinked($awaiting['provider'], $awaiting['id'])) {
            $this->link($customer, $awaiting['provider'], $awaiting['id'], $customer->email);
        }
    }

    private function awaitLink(array $identity): string
    {
        $awaiting = $this->awaiting($identity['email']);
        $sameIdentity = $awaiting !== null && $awaiting['provider'] === $identity['provider'] && $awaiting['id'] === $identity['id'];
        $password = $sameIdentity ? $awaiting['password'] : 'aA1!'.Str::random(40);
        Cache::put(
            $this->cacheKey($identity['email']),
            Crypt::encrypt(['provider' => $identity['provider'], 'id' => $identity['id'], 'password' => $password]),
            now()->addMinutes((int) config('auth.verification.expire', 60) + 5)
        );

        return $password;
    }

    private function awaiting(string $email): ?array
    {
        $payload = Cache::get($this->cacheKey($email));

        return $payload === null ? null : rescue(fn () => Crypt::decrypt($payload), null, false);
    }

    private function cacheKey(string $email): string
    {
        return 'socialauth:signup:'.hash('sha256', strtolower($email));
    }

    private function links(string $provider, string $id)
    {
        return Metadata::where('model_type', (new Customer)->getMorphClass())->where('key', 'social_'.$provider)->where('value', $id);
    }
}
