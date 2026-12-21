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

use Flarum\Extend;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\EmailToken;
use Flarum\User\LoginProvider;
use Flarum\User\RegistrationToken;
use Flarum\User\User;
use FoF\Passport\Events\ParsingResourceOwner;
use FoF\Passport\OAuth\Passport;
use FoF\Passport\ResourceOwner;
use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;

class PassportLoginTest extends TestCase
{
    use RetrievesAuthorizedUsers;
    use PerformsPassportLogin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('fof-oauth', 'fof-passport');

        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
                ['id' => 3, 'username' => 'linked', 'email' => 'linked@machine.local', 'is_email_confirmed' => 1, 'joined_at' => '2021-01-01 00:00:00'],
                ['id' => 4, 'username' => 'existing', 'email' => 'existing@machine.local', 'is_email_confirmed' => 1, 'joined_at' => '2021-01-01 00:00:00'],
            ],
            // Links made by passport 1.x use the same provider name.
            LoginProvider::class => [
                ['id' => 1, 'user_id' => 3, 'provider' => 'passport', 'identifier' => '30', 'created_at' => '2021-01-01 00:00:00'],
            ],
        ]);

        $this->setting('fof-oauth.update_email_from_provider', 0);
        $this->setting('fof-oauth.disable_avatars', 1);
    }

    protected function tearDown(): void
    {
        ResourceOwner::setFields();

        parent::tearDown();
    }

    private function registrationToken(string $location): ?RegistrationToken
    {
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        return isset($query['_flarum_auth']) ? RegistrationToken::find($query['_flarum_auth']) : null;
    }

    #[Test]
    public function the_log_in_route_is_missing_while_passport_is_disabled(): void
    {
        $this->setting('fof-oauth.passport', 0);

        $response = $this->send($this->request('GET', '/auth/passport'));

        $this->assertSame(404, $response->getStatusCode());
    }

    #[Test]
    public function logging_in_redirects_to_the_configured_authorization_url(): void
    {
        $this->enablePassport(['scopes' => 'read-user email']);

        $location = $this->authorize()->getHeaderLine('Location');

        $this->assertStringStartsWith('https://auth.example.com/oauth/authorize?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('the-client-id', $query['client_id']);
        $this->assertSame('code', $query['response_type']);
        $this->assertSame('http://localhost/auth/passport', $query['redirect_uri']);
        $this->assertSame('read-user email', $query['scope']);
        $this->assertNotEmpty($query['state']);
        $this->assertArrayNotHasKey('code_challenge', $query);
    }

    #[Test]
    public function no_scope_is_requested_unless_one_is_configured(): void
    {
        $this->enablePassport();

        parse_str((string) parse_url($this->authorize()->getHeaderLine('Location'), PHP_URL_QUERY), $query);

        $this->assertArrayNotHasKey('scope', $query);
    }

    #[Test]
    public function the_callback_exchanges_the_code_and_reads_the_user_with_the_access_token(): void
    {
        $this->enablePassport();
        $server = $this->fakeServer(['id' => 50, 'email' => 'newcomer@example.com', 'name' => 'newcomer']);

        $this->passportCallback();

        $this->assertCount(2, $server->requests);
        [$tokenRequest, $userRequest] = $server->requests;

        $this->assertSame('POST', $tokenRequest->getMethod());
        $this->assertSame('https://auth.example.com/oauth/token', (string) $tokenRequest->getUri());
        parse_str((string) $tokenRequest->getBody(), $form);
        $this->assertSame('authorization_code', $form['grant_type'] ?? null);
        $this->assertSame('the-code', $form['code'] ?? null);
        $this->assertSame('the-client-id', $form['client_id'] ?? null);
        $this->assertSame('the-client-secret', $form['client_secret'] ?? null);
        $this->assertSame('http://localhost/auth/passport', $form['redirect_uri'] ?? null);

        $this->assertSame('GET', $userRequest->getMethod());
        $this->assertSame('https://auth.example.com/api/user', (string) $userRequest->getUri());
        $this->assertSame('Bearer the-access-token', $userRequest->getHeaderLine('Authorization'));
        $this->assertSame('application/json', $userRequest->getHeaderLine('Accept'));
    }

    #[Test]
    public function a_new_user_signs_up_with_their_email_confirmed_and_their_name_suggested(): void
    {
        $this->enablePassport();
        $this->fakeServer(['id' => 50, 'email' => 'newcomer@example.com', 'name' => 'newcomer']);

        $response = $this->passportCallback('/d/1');

        $this->assertSame(302, $response->getStatusCode());
        $this->assertStringStartsWith('/d/1?_flarum_auth=', $response->getHeaderLine('Location'));
        $this->assertNull($this->loggedInUserId($response));

        $token = $this->registrationToken($response->getHeaderLine('Location'));
        $this->assertNotNull($token);
        $this->assertSame('passport', $token->provider);
        $this->assertSame('50', $token->identifier);
        $this->assertSame(['email' => 'newcomer@example.com'], $token->user_attributes);
        $this->assertSame('newcomer', $token->payload['suggested']['username'] ?? null);

        $signUp = $this->send($this->request('POST', '/api/users', [
            'json' => ['data' => ['type' => 'users', 'attributes' => ['username' => 'newcomer', 'token' => $token->token]]],
        ])->withAttribute('bypassCsrfToken', true));

        $this->assertSame(201, $signUp->getStatusCode(), (string) $signUp->getBody());
        $user = User::where('username', 'newcomer')->firstOrFail();
        $this->assertTrue((bool) $user->is_email_confirmed);
        $this->assertSame($user->id, (int) LoginProvider::where('provider', 'passport')->where('identifier', '50')->value('user_id'));
    }

    #[Test]
    public function configured_field_names_read_nested_user_details(): void
    {
        $this->enablePassport(['id_field' => 'data.user_id', 'email_field' => 'data.mail', 'name_field' => 'data.nickname']);
        $this->fakeServer(['data' => ['user_id' => 'abc-123', 'mail' => 'nested@example.com', 'nickname' => 'nested']]);

        $token = $this->registrationToken($this->passportCallback()->getHeaderLine('Location'));

        $this->assertNotNull($token);
        $this->assertSame('abc-123', $token->identifier);
        $this->assertSame(['email' => 'nested@example.com'], $token->user_attributes);
        $this->assertSame('nested', $token->payload['suggested']['username'] ?? null);
    }

    #[Test]
    public function field_names_set_by_another_extension_apply_when_none_are_configured(): void
    {
        ResourceOwner::setFields(['id' => 'sub']);
        $this->enablePassport();
        $this->fakeServer(['sub' => 'auth0|99', 'email' => 'auth0@example.com']);

        $token = $this->registrationToken($this->passportCallback()->getHeaderLine('Location'));

        $this->assertSame('auth0|99', $token?->identifier);
    }

    #[Test]
    public function an_account_linked_by_passport_1_logs_in_to_that_account(): void
    {
        $this->enablePassport();
        $this->fakeServer(['id' => 30, 'email' => 'existing@machine.local']);

        $response = $this->passportCallback();

        $this->assertSame('/', $response->getHeaderLine('Location'));
        $this->assertSame(3, $this->loggedInUserId($response));
    }

    #[Test]
    public function an_email_matching_an_account_logs_in_to_it_and_links_passport(): void
    {
        $this->enablePassport();
        $this->fakeServer(['id' => 40, 'email' => 'existing@machine.local']);

        $response = $this->passportCallback();

        $this->assertSame('/?_flarum_linked=passport', $response->getHeaderLine('Location'));
        $this->assertSame(4, $this->loggedInUserId($response));
        $this->assertSame(4, (int) LoginProvider::where('provider', 'passport')->where('identifier', '40')->value('user_id'));
    }

    #[Test]
    public function by_default_an_email_matching_an_account_does_not_log_in_to_it(): void
    {
        $this->enablePassport(['email_verified_field' => '']);
        $this->fakeServer(['id' => 40, 'email' => 'existing@machine.local']);

        $response = $this->passportCallback();

        $this->assertNull($this->loggedInUserId($response));
        $this->assertFalse(LoginProvider::where('provider', 'passport')->where('identifier', '40')->exists());
    }

    #[Test]
    public function by_default_a_new_user_confirms_their_email_on_the_forum(): void
    {
        $this->enablePassport(['email_verified_field' => '']);
        $this->fakeServer(['id' => 53, 'email' => 'unconfirmed@example.com', 'name' => 'unconfirmed']);

        $token = $this->registrationToken($this->passportCallback()->getHeaderLine('Location'));

        $this->assertSame([], $token->user_attributes);
        $this->assertSame('unconfirmed@example.com', $token->payload['suggested']['email'] ?? null);

        $signUp = $this->send($this->request('POST', '/api/users', [
            'json' => ['data' => ['type' => 'users', 'attributes' => ['username' => 'unconfirmed', 'email' => 'unconfirmed@example.com', 'token' => $token->token]]],
        ])->withAttribute('bypassCsrfToken', true));

        $this->assertSame(201, $signUp->getStatusCode(), (string) $signUp->getBody());
        $this->assertFalse((bool) User::where('username', 'unconfirmed')->value('is_email_confirmed'));
    }

    #[Test]
    public function by_default_email_sync_does_not_change_the_email(): void
    {
        $this->setting('fof-oauth.update_email_from_provider', 1);
        $this->enablePassport(['email_verified_field' => '']);
        $this->fakeServer(['id' => 30, 'email' => 'changed@machine.local']);

        $this->assertSame(3, $this->loggedInUserId($this->passportCallback()));
        $this->assertFalse(EmailToken::where('user_id', 3)->exists());
    }

    #[Test]
    public function with_an_email_verified_field_an_unverified_email_does_not_log_in_to_the_account_using_it(): void
    {
        $this->enablePassport(['email_verified_field' => 'email_verified_at']);
        $this->fakeServer(['id' => 40, 'email' => 'existing@machine.local', 'email_verified_at' => null]);

        $response = $this->passportCallback();

        $this->assertNull($this->loggedInUserId($response));
        $this->assertFalse(LoginProvider::where('provider', 'passport')->where('identifier', '40')->exists());
        $this->assertSame(0, RegistrationToken::query()->count());
    }

    #[Test]
    #[DataProvider('verifiedValues')]
    public function with_an_email_verified_field_a_verified_email_is_trusted(mixed $verified): void
    {
        $this->enablePassport(['email_verified_field' => 'email_verified_at']);
        $this->fakeServer(['id' => 40, 'email' => 'existing@machine.local', 'email_verified_at' => $verified]);

        $this->assertSame(4, $this->loggedInUserId($this->passportCallback()));
    }

    public static function verifiedValues(): array
    {
        return [[true], [1], ['1'], ['true'], ['TRUE'], ['yes'], ['2024-01-01T00:00:00Z'], ['2024-01-01 00:00:00']];
    }

    #[Test]
    #[DataProvider('unverifiedValues')]
    public function with_an_email_verified_field_a_false_value_is_not_trusted(mixed $verified): void
    {
        $this->enablePassport(['email_verified_field' => 'email_verified_at']);
        $this->fakeServer(['id' => 40, 'email' => 'existing@machine.local', 'email_verified_at' => $verified]);

        $this->assertNull($this->loggedInUserId($this->passportCallback()));
        $this->assertFalse(LoginProvider::where('provider', 'passport')->where('identifier', '40')->exists());
    }

    public static function unverifiedValues(): array
    {
        return [[false], [0], [2], ['0'], ['false'], ['no'], [''], ['pending'], [[]], ['0000-00-00 00:00:00'], ['2024-13-45'], ['2024-01-01 is not a date']];
    }

    #[Test]
    public function user_details_without_an_id_are_refused(): void
    {
        $this->enablePassport();
        $this->fakeServer(['email' => 'noid@example.com']);

        $response = $this->passportCallback();

        $this->assertMisconfigured($response);
        $this->assertNull($this->loggedInUserId($response));
        $this->assertSame(0, RegistrationToken::query()->count());
        $this->assertFalse(LoginProvider::where('identifier', '')->exists());
    }

    #[Test]
    public function user_details_without_an_email_are_refused(): void
    {
        $this->enablePassport();
        $this->fakeServer(['id' => 60]);

        $response = $this->passportCallback();

        $this->assertSame(401, $response->getStatusCode());
        $this->assertSame(0, RegistrationToken::query()->count());
    }

    #[Test]
    public function an_html_page_instead_of_user_details_is_refused_without_a_server_error(): void
    {
        $this->enablePassport();
        $this->fakeServer('<html><body>Log in</body></html>');

        $response = $this->passportCallback();

        $this->assertMisconfigured($response);
        $this->assertNull($this->loggedInUserId($response));
    }

    #[Test]
    public function an_html_page_instead_of_a_token_is_refused_without_a_server_error(): void
    {
        $this->enablePassport();
        $server = $this->fakeServer(['id' => 30, 'email' => 'linked@machine.local'], '<html><body>Not found</body></html>');

        $response = $this->passportCallback();

        $this->assertMisconfigured($response);
        $this->assertCount(1, $server->requests);
        $this->assertNull($this->loggedInUserId($response));
    }

    #[Test]
    public function a_token_response_without_an_access_token_is_refused_without_a_server_error(): void
    {
        $this->enablePassport();
        $server = $this->fakeServer(['id' => 30, 'email' => 'linked@machine.local'], ['token_type' => 'Bearer'], 200);

        $response = $this->passportCallback();

        $this->assertMisconfigured($response);
        $this->assertCount(1, $server->requests);
        $this->assertNull($this->loggedInUserId($response));
    }

    #[Test]
    public function an_unreachable_token_url_is_refused_without_a_server_error(): void
    {
        $this->enablePassport();
        $this->fakeServer(['id' => 30, 'email' => 'linked@machine.local'])->unreachablePath = '/oauth/token';

        $response = $this->passportCallback();

        $this->assertMisconfigured($response);
        $this->assertNull($this->loggedInUserId($response));
    }

    #[Test]
    public function an_unreachable_user_url_is_refused_without_a_server_error(): void
    {
        $this->enablePassport();
        $this->fakeServer(['id' => 30, 'email' => 'linked@machine.local'])->unreachablePath = '/api/user';

        $response = $this->passportCallback();

        $this->assertMisconfigured($response);
        $this->assertNull($this->loggedInUserId($response));
    }

    #[Test]
    #[DataProvider('unusableUrls')]
    public function a_missing_or_relative_url_is_refused_before_redirecting(string $key, string $url): void
    {
        $this->enablePassport([$key => $url]);
        $this->fakeServer(['id' => 30, 'email' => 'linked@machine.local']);

        $this->assertMisconfigured($this->send($this->request('GET', '/auth/passport')));
    }

    public static function unusableUrls(): array
    {
        return [['authorize_url', ''], ['token_url', '/oauth/token'], ['user_url', 'auth.example.com/api/user'], ['authorize_url', 'ftp://auth.example.com/authorize']];
    }

    #[Test]
    public function a_boolean_user_id_is_refused(): void
    {
        $this->enablePassport(['id_field' => 'active']);
        $this->fakeServer(['id' => 30, 'active' => true, 'email' => 'linked@machine.local']);

        $response = $this->passportCallback();

        $this->assertMisconfigured($response);
        $this->assertSame(0, LoginProvider::where('identifier', '1')->count());
    }

    #[Test]
    public function a_user_id_of_zero_is_refused(): void
    {
        $this->enablePassport();
        $this->fakeServer(['id' => 0, 'email' => 'zero@example.com']);

        $response = $this->passportCallback();

        $this->assertMisconfigured($response);
        $this->assertSame(0, RegistrationToken::query()->count());
    }

    #[Test]
    public function a_user_id_longer_than_flarum_stores_is_refused(): void
    {
        $this->enablePassport();
        $this->fakeServer(['id' => str_repeat('a', 101), 'email' => 'long@example.com']);

        $response = $this->passportCallback();

        $this->assertMisconfigured($response);
        $this->assertSame(0, RegistrationToken::query()->count());
    }

    #[Test]
    public function a_user_id_of_the_longest_length_flarum_stores_is_accepted(): void
    {
        $this->enablePassport();
        $this->fakeServer(['id' => str_repeat('a', 100), 'email' => 'longest@example.com']);

        $token = $this->registrationToken($this->passportCallback()->getHeaderLine('Location'));

        $this->assertSame(str_repeat('a', 100), $token?->identifier);
    }

    #[Test]
    public function linking_an_account_reads_the_avatar_from_the_configured_field(): void
    {
        $this->enablePassport(['avatar_field' => 'picture']);
        $passport = $this->app()->getContainer()->make(Passport::class);
        $user = new ResourceOwner(['id' => 1, 'picture' => 'https://cdn.example.com/a.png', 'avatar' => 'https://cdn.example.com/b.png'], ['avatar' => 'picture']);

        $this->assertSame('https://cdn.example.com/a.png', $passport->avatarUrl($user, 'token'));
        $this->assertNull($passport->avatarUrl(new ResourceOwner(['picture' => '/a.png'], ['avatar' => 'picture']), 'token'));
    }

    #[Test]
    public function an_error_field_left_empty_is_not_an_error(): void
    {
        $this->enablePassport();
        $this->fakeServer(['id' => 30, 'email' => 'linked@machine.local', 'error' => '']);

        $this->assertSame(3, $this->loggedInUserId($this->passportCallback()));
    }

    #[Test]
    public function an_avatar_that_is_not_an_absolute_url_is_ignored_and_sign_up_still_works(): void
    {
        $this->setting('fof-oauth.disable_avatars', 0);
        $this->enablePassport(['avatar_field' => 'picture']);
        $this->fakeServer(['id' => 51, 'email' => 'pictured@example.com', 'name' => 'pictured', 'picture' => '/storage/avatars/a.png']);

        $token = $this->registrationToken($this->passportCallback()->getHeaderLine('Location'));
        $this->assertSame(['email' => 'pictured@example.com'], $token->user_attributes);

        $signUp = $this->send($this->request('POST', '/api/users', [
            'json' => ['data' => ['type' => 'users', 'attributes' => ['username' => 'pictured', 'token' => $token->token]]],
        ])->withAttribute('bypassCsrfToken', true));

        $this->assertSame(201, $signUp->getStatusCode(), (string) $signUp->getBody());
    }

    #[Test]
    public function an_absolute_avatar_url_is_provided_when_an_avatar_field_is_configured(): void
    {
        $this->setting('fof-oauth.disable_avatars', 0);
        $this->enablePassport(['avatar_field' => 'picture']);
        $this->fakeServer(['id' => 52, 'email' => 'pictured@example.com', 'picture' => 'https://cdn.example.com/a.png']);

        $token = $this->registrationToken($this->passportCallback()->getHeaderLine('Location'));

        $this->assertSame('https://cdn.example.com/a.png', $token->user_attributes['avatar_url'] ?? null);
    }

    #[Test]
    public function a_changed_email_starts_an_email_change_when_fof_oauth_syncs_emails(): void
    {
        $this->setting('fof-oauth.update_email_from_provider', 1);
        $this->enablePassport();
        $this->fakeServer(['id' => 30, 'email' => 'changed@machine.local']);

        $this->assertSame(3, $this->loggedInUserId($this->passportCallback()));
        $this->assertSame('linked@machine.local', User::findOrFail(3)->email);
        $this->assertTrue(EmailToken::where('user_id', 3)->where('email', 'changed@machine.local')->exists());
    }

    private function assertMisconfigured(ResponseInterface $response): void
    {
        $this->assertSame(401, $response->getStatusCode());
        $this->assertMatchesRegularExpression('/provider_misconfigured|set up correctly/', (string) $response->getBody());
    }

    #[Test]
    public function a_code_the_server_rejects_logs_nobody_in(): void
    {
        $this->enablePassport();
        $server = $this->fakeServer(['id' => 30, 'email' => 'linked@machine.local'], ['error' => 'invalid_grant', 'error_description' => 'The code has expired.']);

        $response = $this->passportCallback();

        $this->assertSame(401, $response->getStatusCode());
        $this->assertCount(1, $server->requests);
        $this->assertNull($this->loggedInUserId($response));
    }

    #[Test]
    public function a_callback_with_the_wrong_state_never_reaches_the_server(): void
    {
        $this->enablePassport();
        $server = $this->fakeServer(['id' => 30, 'email' => 'linked@machine.local']);

        $response = $this->passportCallback('/', 'tampered');

        $this->assertSame(401, $response->getStatusCode());
        $this->assertSame([], $server->requests);
        $this->assertNull($this->loggedInUserId($response));
    }

    #[Test]
    public function listeners_can_change_the_user_details_before_they_are_read(): void
    {
        $this->extend((new Extend\Event())->listen(ParsingResourceOwner::class, function (ParsingResourceOwner $event) {
            $event->response['id'] = $event->response['uuid'];
        }));
        $this->enablePassport();
        $this->fakeServer(['uuid' => 'from-listener', 'email' => 'listener@example.com']);

        $token = $this->registrationToken($this->passportCallback()->getHeaderLine('Location'));

        $this->assertSame('from-listener', $token?->identifier);
    }

    #[Test]
    public function the_custom_button_label_is_sent_with_the_provider(): void
    {
        $this->enablePassport(['button_title' => 'Log in with Example']);

        $this->assertSame('Log in with Example', $this->forumProvider()['label']);
    }

    #[Test]
    public function without_a_custom_button_label_fof_oauth_labels_the_button(): void
    {
        $this->enablePassport(['button_title' => '']);

        $this->assertNull($this->forumProvider()['label']);
    }

    private function forumProvider(): array
    {
        $response = $this->send($this->request('GET', '/api'));
        $providers = json_decode((string) $response->getBody(), true)['data']['attributes']['fof-oauth'];

        return Arr::first($providers, fn ($provider) => ($provider['name'] ?? null) === 'passport');
    }
}
