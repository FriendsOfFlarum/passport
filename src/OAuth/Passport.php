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
use FoF\OAuth\Provider;
use FoF\Passport\Providers\PassportProvider;
use FoF\Passport\ResourceOwner;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Arr;
use League\OAuth2\Client\Provider\AbstractProvider;

/**
 * Logs in with any OAuth 2 server, such as a Laravel app running Laravel Passport, configured in the settings.
 */
class Passport extends Provider
{
    public function __construct(
        SettingsRepositoryInterface $settings,
        protected Dispatcher $events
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
            'events' => $this->events,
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
     * Without an email verified field the server is trusted for every address, as passport has always done: it is
     * the forum's own user database. With one, only an address whose field is set (true, or a verification date as
     * Laravel's `email_verified_at`) is trusted.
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
            return $email;
        }

        $verified = Arr::get($user->toArray(), $field);

        return $verified !== null && $verified !== false && $verified !== '' && $verified !== 0 ? $email : null;
    }
}
