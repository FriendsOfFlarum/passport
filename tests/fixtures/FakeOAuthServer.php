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

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

class FakeOAuthServer
{
    /** @var RequestInterface[] */
    public array $requests = [];

    /** A path, such as /oauth/token, whose requests fail as if the server could not be reached. */
    public ?string $unreachablePath = null;

    /**
     * @param array<mixed>|string      $user       the user details body; a string is sent as HTML
     * @param array<mixed>|string|null $tokenError the token endpoint's error body (a string is sent as HTML), or null
     *                                             to issue a token
     */
    public function __construct(
        public array|string $user,
        public array|string|null $tokenError = null,
        public int $tokenErrorStatus = 400
    ) {
    }

    public function client(): Client
    {
        return new Client(['handler' => function (RequestInterface $request) {
            $this->requests[] = $request;
            $uri = $request->getUri();

            if ($uri->getPath() === $this->unreachablePath) {
                return Create::rejectionFor(new ConnectException('Could not resolve host: '.$uri->getHost(), $request));
            }

            return Create::promiseFor(match ($uri->getScheme().'://'.$uri->getHost().$uri->getPath()) {
                'https://auth.example.com/oauth/token' => match (true) {
                    $this->tokenError === null   => $this->json(200, ['access_token' => 'the-access-token', 'token_type' => 'Bearer', 'expires_in' => 3600]),
                    is_string($this->tokenError) => new Response(200, ['Content-Type' => 'text/html'], $this->tokenError),
                    default                      => $this->json($this->tokenErrorStatus, $this->tokenError),
                },
                'https://auth.example.com/api/user' => is_string($this->user)
                    ? new Response(200, ['Content-Type' => 'text/html'], $this->user)
                    : $this->json(200, $this->user),
                default => $this->json(404, ['error' => 'unexpected request to '.$uri]),
            });
        }]);
    }

    /**
     * @param array<mixed> $body
     */
    private function json(int $status, array $body): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], (string) json_encode($body));
    }
}
