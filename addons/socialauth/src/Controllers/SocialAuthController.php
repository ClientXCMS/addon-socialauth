<?php

/*
 * This file is part of the CLIENTXCMS project.
 * This file is the property of the CLIENTXCMS association. Any unauthorized use, reproduction, or download is prohibited.
 * For more information, please consult our support: clientxcms.com/client/support.
 * Year: 2024
 */

namespace App\Addons\SocialAuth\Controllers;

use App\Addons\SocialAuth\Models\ProviderEntity;
use App\Addons\SocialAuth\Providers\SocialAuthProviderInterface;
use App\Addons\SocialAuth\Services\SocialAccountService;
use App\Helpers\Countries;
use App\Http\Controllers\Admin\AbstractCrudController;
use App\Models\Account\Customer;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;
use Session;

class SocialAuthController extends AbstractCrudController
{
    public function __construct(private readonly SocialAccountService $accounts) {}

    public function authorizeProvider($provider)
    {
        $provider = ProviderEntity::where('name', $provider)->where('enabled', true)->first();
        if (! $provider) {
            abort(404);
        }
        $provider = $provider->provider();
        if (! $provider) {
            abort(404);
        }
        $url = $provider->getAuthorizationUrl();
        Session::put('oauth2state', $provider->getState());
        Session::put('oauth2pkceCode', $provider->getPkceCode());

        return redirect($url);
    }

    public function showUnlink(string $provider)
    {
        $provider = $this->knownProvider($provider);
        if (! auth('web')->user()->hasMetadata('social_'.$provider->name())) {
            return redirect()->route('front.profile.index');
        }

        return view('socialauth::unlink', [
            'provider' => $provider,
            'needsPassword' => $this->accounts->isLastSocialSignIn(auth('web')->user(), $provider->name()),
        ]);
    }

    public function unlinkProvider(string $provider, Request $request)
    {
        $provider = $this->knownProvider($provider);
        $customer = auth('web')->user();
        if ($this->accounts->isLastSocialSignIn($customer, $provider->name())) {
            $request->validate(['current_password' => ['required', 'string', 'current_password:web']]);
        }
        $this->accounts->unlink($customer, $provider->name());

        return redirect()->route('front.profile.index')->with('success', __('socialauth::messages.unlinked'));
    }

    public function callback($provider, Request $request)
    {
        /** @var ProviderEntity|null $provider */
        $provider = ProviderEntity::where('name', $provider)->where('enabled', true)->first();
        if (! $provider) {
            abort(404);
        }
        $provider = $provider->provider();
        if (! $provider) {
            abort(404);
        }
        $state = Session::pull('oauth2state');
        $pkceCode = Session::pull('oauth2pkceCode');
        if (empty($state) || $state !== $request->state) {
            abort(403);
        }
        $provider->setPkceCode($pkceCode);
        try {
            $token = $provider->getAccessToken('authorization_code', [
                'code' => $request->code,
            ]);
            $identity = $this->identity($provider->name(), $provider->getResourceOwner($token));
            if (auth('web')->check()) {
                return $this->linkCurrentCustomer($identity);
            }
            $customer = $this->accounts->linkedCustomer($identity['provider'], $identity['id']);

            return $customer ? $this->signIn($customer) : $this->startSignUp($identity);
        } catch (\Throwable $e) {
            logger()->error($e->getMessage());
        }

        return $this->failed();
    }

    public function finish()
    {
        $identity = $this->accounts->remembered();
        if ($identity === null) {
            return redirect()->route('login');
        }
        if (! $this->accounts->signUpIsOpen()) {
            return $this->signUpClosed();
        }

        return view('socialauth::finish', [
            'email' => $identity['email'],
            'firstname' => $identity['firstname'],
            'lastname' => $identity['lastname'],
            'countries' => Countries::names(),
        ]);
    }

    public function finishSignup(Request $request)
    {
        $identity = $this->accounts->remembered();
        if ($identity === null) {
            return redirect()->route('login');
        }
        if (! $this->accounts->signUpIsOpen()) {
            return $this->signUpClosed();
        }

        return $this->accounts->signUp($request, $identity);
    }

    private function knownProvider(string $name): SocialAuthProviderInterface
    {
        return ProviderEntity::where('name', $name)->first()?->provider() ?? abort(404);
    }

    private function identity(string $provider, $owner): array
    {
        // Some providers leave a field out, and their accessors do not all accept it.
        $read = fn (string $getter) => method_exists($owner, $getter) ? rescue(fn () => $owner->$getter(), null, false) : null;
        $id = (string) $owner->getId();
        if ($id === '') {
            throw new \UnexpectedValueException('The provider '.$provider.' returned no account identifier.');
        }

        return [
            'provider' => $provider,
            'id' => $id,
            'email' => strtolower((string) $read('getEmail')),
            'firstname' => $read('getFirstName'),
            'lastname' => $read('getLastName'),
        ];
    }

    private function linkCurrentCustomer(array $identity)
    {
        if ($this->accounts->isLinked($identity['provider'], $identity['id'])) {
            return redirect()->route('front.profile.index')->with('error', __('socialauth::messages.already_linked'));
        }
        $this->accounts->link(auth('web')->user(), $identity['provider'], $identity['id'], $identity['email']);

        return redirect()->route('front.profile.index')->with('success', __('socialauth::messages.linked'));
    }

    private function signIn(Customer $customer)
    {
        if (! $customer->getMetadata('signup_social')) {
            return $this->failed();
        }
        \Auth::login($customer);
        event(new Login('web', $customer, false));

        return redirect()->route('front.client.index')->with('success', __('socialauth::messages.logged_in'));
    }

    private function startSignUp(array $identity)
    {
        if (! $this->accounts->signUpIsOpen()) {
            return $this->signUpClosed();
        }
        if ($identity['email'] === '') {
            return redirect()->route('register')->with('error', __('socialauth::messages.email_missing'));
        }
        $this->accounts->remember($identity);

        return redirect()->route('socialauth.finish')->with('info', __('socialauth::messages.finish_signup'));
    }

    private function signUpClosed()
    {
        return redirect()->route('login')->with('error', __('auth.register.error_registration_disabled'));
    }

    private function failed()
    {
        return redirect()->route('login')->with('error', __('socialauth::messages.error'));
    }
}
