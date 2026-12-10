<?php

/*
 * This file is part of fof/passport.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Passport\Tests\fixtures;

use Flarum\Settings\SettingsRepositoryInterface;
use FoF\Passport\OAuth\Passport;
use Illuminate\Contracts\Events\Dispatcher;
use League\OAuth2\Client\Provider\AbstractProvider;
use Psr\Log\NullLogger;

class PassportWithFakeServer extends Passport
{
    public function __construct(SettingsRepositoryInterface $settings, Dispatcher $events, private FakeOAuthServer $server)
    {
        parent::__construct($settings, $events, new NullLogger());
    }

    public function provider(string $redirectUri): AbstractProvider
    {
        $client = parent::provider($redirectUri);
        $client->setHttpClient($this->server->client());

        return $client;
    }
}
