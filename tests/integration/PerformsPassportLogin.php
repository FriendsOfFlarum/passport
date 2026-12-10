<?php

/*
 * This file is part of fof/passport.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Passport\Tests\integration;

use Dflydev\FigCookies\SetCookies;
use Flarum\Settings\SettingsRepositoryInterface;
use FoF\Passport\OAuth\Passport;
use FoF\Passport\Tests\fixtures\FakeOAuthServer;
use FoF\Passport\Tests\fixtures\PassportWithFakeServer;
use Illuminate\Contracts\Events\Dispatcher;
use Psr\Http\Message\ResponseInterface;

trait PerformsPassportLogin
{
    protected function enablePassport(array $settings = []): void
    {
        $settings += [
            'authorize_url' => 'https://auth.example.com/oauth/authorize',
            'token_url'     => 'https://auth.example.com/oauth/token',
            'user_url'      => 'https://auth.example.com/api/user',
            'client_id'     => 'the-client-id',
            'client_secret' => 'the-client-secret',
            // Most tests are about other things than email trust, so they trust every email.
            'email_verified_field' => '*',
        ];

        $this->setting('fof-oauth.passport', 1);

        foreach ($settings as $key => $value) {
            $this->setting("fof-oauth.passport.$key", $value);
        }
    }

    /**
     * @param array<mixed>|string      $user
     * @param array<mixed>|string|null $tokenError
     */
    protected function fakeServer(array|string $user, array|string|null $tokenError = null, int $tokenErrorStatus = 400): FakeOAuthServer
    {
        $server = new FakeOAuthServer($user, $tokenError, $tokenErrorStatus);
        $container = $this->app()->getContainer();

        $container->instance(Passport::class, new PassportWithFakeServer(
            $container->make(SettingsRepositoryInterface::class),
            $container->make(Dispatcher::class),
            $server
        ));

        return $server;
    }

    protected function authorize(string $returnTo = '/'): ResponseInterface
    {
        $response = $this->send($this->request('GET', '/auth/passport')->withQueryParams(['returnTo' => $returnTo]));

        $this->assertSame(302, $response->getStatusCode(), 'Expected a redirect to the OAuth server');

        return $response;
    }

    protected function passportCallback(string $returnTo = '/', ?string $state = null): ResponseInterface
    {
        $init = $this->authorize($returnTo);

        parse_str((string) parse_url($init->getHeaderLine('Location'), PHP_URL_QUERY), $query);

        return $this->send(
            $this->request('GET', '/auth/passport')
                ->withQueryParams(['code' => 'the-code', 'state' => $state ?? $query['state']])
                ->withCookieParams($this->cookiesFrom($init))
        );
    }

    /**
     * The user the forum sees on the next request made with the response's cookies, or null for a guest.
     */
    protected function loggedInUserId(ResponseInterface $response): ?int
    {
        $next = $this->send($this->request('GET', '/api')->withCookieParams($this->cookiesFrom($response)));

        $this->assertSame(200, $next->getStatusCode());

        $actor = json_decode((string) $next->getBody(), true)['data']['relationships']['actor']['data'] ?? null;

        return $actor === null ? null : (int) $actor['id'];
    }

    /**
     * @return array<string, string>
     */
    protected function cookiesFrom(ResponseInterface $response): array
    {
        $cookies = [];

        foreach (SetCookies::fromResponse($response)->getAll() as $cookie) {
            $cookies[$cookie->getName()] = (string) $cookie->getValue();
        }

        return $cookies;
    }
}
