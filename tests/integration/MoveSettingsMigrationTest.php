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

use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;

class MoveSettingsMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('fof-oauth', 'fof-passport');
    }

    private function migration(): array
    {
        return require __DIR__.'/../../migrations/2026_12_10_000000_move_settings_to_fof_oauth.php';
    }

    private function settings(): array
    {
        return $this->database()->table('settings')->where('key', 'like', 'fof-%passport%')->pluck('value', 'key')->all();
    }

    #[Test]
    public function passport_1_settings_move_to_fof_oauth_and_enable_the_provider(): void
    {
        $this->database()->table('settings')->insert([
            ['key' => 'fof-passport.app_auth_url', 'value' => 'https://example.com/oauth/authorize'],
            ['key' => 'fof-passport.app_token_url', 'value' => 'https://example.com/oauth/token'],
            ['key' => 'fof-passport.app_user_url', 'value' => 'https://example.com/api/user'],
            ['key' => 'fof-passport.app_id', 'value' => '3'],
            ['key' => 'fof-passport.app_secret', 'value' => 'secret'],
            ['key' => 'fof-passport.app_oauth_scopes', 'value' => 'read-user'],
            ['key' => 'fof-passport.button_title', 'value' => 'Log in with Example'],
            ['key' => 'fof-passport.button_icon', 'value' => 'fas fa-key'],
        ]);

        $this->migration()['up']($this->database()->getSchemaBuilder());

        $this->assertSame([
            'fof-oauth.passport'               => '1',
            'fof-oauth.passport.authorize_url' => 'https://example.com/oauth/authorize',
            'fof-oauth.passport.button_icon'   => 'fas fa-key',
            'fof-oauth.passport.button_title'  => 'Log in with Example',
            'fof-oauth.passport.client_id'     => '3',
            'fof-oauth.passport.client_secret' => 'secret',
            'fof-oauth.passport.scopes'        => 'read-user',
            'fof-oauth.passport.token_url'     => 'https://example.com/oauth/token',
            'fof-oauth.passport.user_url'      => 'https://example.com/api/user',
        ], $this->sorted($this->settings()));
    }

    #[Test]
    public function an_unconfigured_passport_is_not_enabled(): void
    {
        $this->database()->table('settings')->insert(['key' => 'fof-passport.button_title', 'value' => 'Hello']);

        $this->migration()['up']($this->database()->getSchemaBuilder());

        $this->assertSame(['fof-oauth.passport.button_title' => 'Hello'], $this->settings());
    }

    #[Test]
    public function a_partly_configured_passport_is_not_enabled(): void
    {
        $this->database()->table('settings')->insert([
            ['key' => 'fof-passport.app_id', 'value' => '3'],
            ['key' => 'fof-passport.app_secret', 'value' => 'secret'],
            ['key' => 'fof-passport.app_token_url', 'value' => 'https://example.com/oauth/token'],
            ['key' => 'fof-passport.app_user_url', 'value' => 'https://example.com/api/user'],
        ]);

        $this->migration()['up']($this->database()->getSchemaBuilder());

        $this->assertArrayNotHasKey('fof-oauth.passport', $this->settings());
    }

    #[Test]
    public function an_existing_fof_oauth_setting_is_kept(): void
    {
        $this->database()->table('settings')->insert([
            ['key' => 'fof-passport.app_id', 'value' => 'old'],
            ['key' => 'fof-oauth.passport.client_id', 'value' => 'new'],
            ['key' => 'fof-oauth.passport', 'value' => '0'],
        ]);

        $this->migration()['up']($this->database()->getSchemaBuilder());

        $this->assertSame([
            'fof-oauth.passport'           => '0',
            'fof-oauth.passport.client_id' => 'new',
        ], $this->sorted($this->settings()));
    }

    #[Test]
    public function rolling_back_restores_the_passport_1_settings_and_migrating_again_moves_them(): void
    {
        $before = [
            'fof-passport.app_auth_url'  => 'https://example.com/oauth/authorize',
            'fof-passport.app_id'        => '3',
            'fof-passport.app_secret'    => 'secret',
            'fof-passport.app_token_url' => 'https://example.com/oauth/token',
            'fof-passport.app_user_url'  => 'https://example.com/api/user',
            'fof-passport.button_title'  => 'Log in with Example',
        ];

        foreach ($before as $key => $value) {
            $this->database()->table('settings')->insert(['key' => $key, 'value' => $value]);
        }

        $migration = $this->migration();
        $schema = $this->database()->getSchemaBuilder();

        $migration['up']($schema);
        $after = $this->sorted($this->settings());
        $this->assertSame('1', $after['fof-oauth.passport']);

        $migration['down']($schema);
        $this->assertSame($before, $this->sorted($this->settings()));

        $migration['up']($schema);
        $this->assertSame($after, $this->sorted($this->settings()));
    }

    private function sorted(array $settings): array
    {
        ksort($settings);

        return $settings;
    }
}
