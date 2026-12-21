<?php

/*
 * This file is part of fof/passport.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Passport\OAuth;

use Flarum\Forum\Auth\Registration;
use Flarum\Settings\SettingsRepositoryInterface;
use FoF\OAuth\Errors\AuthenticationException;
use FoF\OAuth\Provider;
use FoF\Passport\Providers\PassportProvider;
use FoF\Passport\ResourceOwner;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Arr;
use League\OAuth2\Client\Provider\AbstractProvider;
use Psr\Log\LoggerInterface;

class Passport extends Provider
{
    public function __construct(
        SettingsRepositoryInterface $settings,
        protected Dispatcher $events,
        protected LoggerInterface $logger
    ) {
        parent::__construct($settings);
    }

    public function name(): string
    {
        return 'passport';
    }

    public function icon(): string
    {
        return $this->getSetting('button_icon') ?: 'far fa-id-card';
    }

    public function label(): ?string
    {
        return $this->getSetting('button_title');
    }

    public function link(): string
    {
        return 'https://laravel.com/docs/passport';
    }

    public function fields(): array
    {
        return [
            'authorize_url'        => 'required',
            'token_url'            => 'required',
            'user_url'             => 'required',
            'client_id'            => 'required',
            'client_secret'        => 'required',
            'scopes'               => '',
            'id_field'             => '',
            'email_field'          => '',
            'email_verified_field' => '',
            'name_field'           => '',
            'avatar_field'         => '',
            'button_title'         => '',
            'button_icon'          => '',
        ];
    }

    public function provider(string $redirectUri): AbstractProvider
    {
        foreach (['authorize_url', 'token_url', 'user_url'] as $key) {
            $url = $this->getSetting($key);

            // An empty URL would make the redirect return to /auth/passport, which starts over in a loop.
            if (filter_var($url, FILTER_VALIDATE_URL) === false || !preg_match('~^https?://~i', $url)) {
                $this->logger->error("[OAuth][passport] The Passport provider is misconfigured: $key is not an http(s) URL.");

                throw new AuthenticationException('provider_misconfigured');
            }
        }

        return new PassportProvider([
            'clientId'                => $this->getSetting('client_id'),
            'clientSecret'            => $this->getSetting('client_secret'),
            'redirectUri'             => $redirectUri,
            'urlAuthorize'            => $this->getSetting('authorize_url'),
            'urlAccessToken'          => $this->getSetting('token_url'),
            'urlResourceOwnerDetails' => $this->getSetting('user_url'),
            'fields'                  => [
                'id'     => $this->getSetting('id_field'),
                'email'  => $this->getSetting('email_field'),
                'name'   => $this->getSetting('name_field'),
                'avatar' => $this->getSetting('avatar_field'),
            ],
            'events'  => $this->events,
            'logger'  => $this->logger,
            'timeout' => 10,
        ]);
    }

    public function options(): array
    {
        $scopes = trim($this->getSetting('scopes'));

        return $scopes === '' ? [] : ['scope' => $scopes];
    }

    public function pkceEnabled(): bool
    {
        return false;
    }

    /**
     * @param ResourceOwner $user
     */
    public function suggestions(Registration $registration, mixed $user, string $token): void
    {
        $this->verifyEmail($email = $user->getEmail());

        if ($this->getProviderVerifiedEmail($user, $token) !== null) {
            $registration->provideTrustedEmail($email);
        } else {
            $registration->suggestEmail($email);
        }

        $registration
            ->suggestUsername($user->getName() ?? '')
            ->setPayload($user->toArray());

        $this->provideAvatar($registration, $user->getAvatarUrl());
    }

    /**
     * @param ResourceOwner $user
     */
    public function avatarUrl(mixed $user, string $token): ?string
    {
        return $user->getAvatarUrl();
    }

    /**
     * Trusting every address is opt-in (`*`): a server that lets users set an unconfirmed address would let them log
     * in to the forum account that uses it.
     *
     * @param ResourceOwner $user
     */
    public function getProviderVerifiedEmail(mixed $user, string $token): ?string
    {
        $email = $user->getEmail();
        $field = $this->getSetting('email_verified_field');

        if ($email === null) {
            return null;
        }

        if ($field === '') {
            return null;
        }

        if ($field === '*') {
            return $email;
        }

        return $this->isVerified(Arr::get($user->toArray(), $field)) ? $email : null;
    }

    /**
     * Servers such as Laravel record verification as a nullable date (`email_verified_at`) rather than a flag.
     */
    protected function isVerified(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return $value === 1;
        }

        if (!is_string($value)) {
            return false;
        }

        $value = strtolower(trim($value));

        if (in_array($value, ['1', 'true', 'yes'], true)) {
            return true;
        }

        // A zero date such as 0000-00-00 means "not verified" in some databases.
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})([ t]\d{2}:\d{2}(:\d{2}(\.\d+)?)?(z|[+-]\d{2}:?\d{2})?)?$/', $value, $m) === 1
            && (int) $m[1] > 0
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }
}
