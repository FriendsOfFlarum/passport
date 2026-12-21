<?php

/*
 * This file is part of fof/passport.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Passport\Providers;

use FoF\Passport\Events\ParsingResourceOwner;
use FoF\Passport\ResourceOwner;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Contracts\Events\Dispatcher;
use InvalidArgumentException;
use League\OAuth2\Client\Provider\AbstractProvider;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use League\OAuth2\Client\Token\AccessToken;
use League\OAuth2\Client\Tool\BearerAuthorizationTrait;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use UnexpectedValueException;

class PassportProvider extends AbstractProvider
{
    use BearerAuthorizationTrait;

    protected string $urlAuthorize = '';

    protected string $urlAccessToken = '';

    protected string $urlResourceOwnerDetails = '';

    /**
     * @var array<string, string> Resource owner field names, keyed by `id`, `email`, `name` and `avatar`.
     */
    protected array $fields = [];

    protected ?Dispatcher $events = null;

    protected ?LoggerInterface $logger = null;

    public function getBaseAuthorizationUrl(): string
    {
        return $this->urlAuthorize;
    }

    public function getBaseAccessTokenUrl(array $params): string
    {
        return $this->urlAccessToken;
    }

    public function getResourceOwnerDetailsUrl(AccessToken $token): string
    {
        return $this->urlResourceOwnerDetails;
    }

    protected function getDefaultScopes(): array
    {
        return [];
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    protected function getAuthorizationParameters(array $options): array
    {
        $params = parent::getAuthorizationParameters($options);

        if (($params['scope'] ?? null) === '') {
            unset($params['scope']);
        }

        return $params;
    }

    /**
     * @param mixed                $grant
     * @param array<string, mixed> $options
     *
     * @throws IdentityProviderException when the token URL answers with something other than a token
     */
    public function getAccessToken($grant, array $options = [])
    {
        try {
            return parent::getAccessToken($grant, $options);
        } catch (UnexpectedValueException|InvalidArgumentException $e) {
            throw $this->misconfigured('the token URL did not return an access token: '.$e->getMessage());
        } catch (GuzzleException $e) {
            throw $this->misconfigured('the token URL could not be reached: '.$e->getMessage());
        }
    }

    /**
     * @throws IdentityProviderException when the user URL answers with something other than JSON, such as a login page
     *
     * @return array<mixed>
     */
    protected function fetchResourceOwnerDetails(AccessToken $token): array
    {
        try {
            return parent::fetchResourceOwnerDetails($token);
        } catch (UnexpectedValueException $e) {
            throw $this->misconfigured('the user details URL did not return JSON: '.$e->getMessage());
        } catch (GuzzleException $e) {
            throw $this->misconfigured('the user details URL could not be reached: '.$e->getMessage());
        }
    }

    /**
     * Without it, Laravel answers an unauthenticated API request with a redirect to its HTML login page.
     */
    protected function getDefaultHeaders(): array
    {
        return ['Accept' => 'application/json'];
    }

    /**
     * @param array<mixed>|string $data
     *
     * @throws IdentityProviderException
     */
    protected function checkResponse(ResponseInterface $response, $data): void
    {
        $status = $response->getStatusCode();

        if ($status >= 400 || (is_array($data) && !empty($data['error']))) {
            $error = is_array($data)
                ? ($data['error_description'] ?? $data['message'] ?? $data['error'] ?? $response->getReasonPhrase())
                : $response->getReasonPhrase();

            throw new IdentityProviderException(is_string($error) ? $error : $response->getReasonPhrase(), $status, $data);
        }
    }

    /**
     * @param array<mixed> $response
     *
     * @throws IdentityProviderException when the user has no ID, which would make every such user the same account, or one too long to store
     */
    protected function createResourceOwner(array $response, AccessToken $token): ResourceOwner
    {
        $this->events?->dispatch(new ParsingResourceOwner($response));

        $owner = new ResourceOwner($response, $this->fields);

        if ($owner->getId() === null) {
            throw $this->misconfigured('the user details have no integer or text user ID other than 0');
        }

        // Flarum's login_providers.identifier column holds 100 characters.
        if (mb_strlen($owner->getId()) > 100) {
            throw $this->misconfigured('the user ID is longer than 100 characters');
        }

        return $owner;
    }

    /**
     * The detail goes to the log only: FoF OAuth shows the exception's message to the user, translated when it is
     * one of its error codes.
     */
    protected function misconfigured(string $reason): IdentityProviderException
    {
        $this->logger?->error("[OAuth][passport] The Passport provider is misconfigured: $reason.");

        return new IdentityProviderException('provider_misconfigured', 0, $reason);
    }
}
