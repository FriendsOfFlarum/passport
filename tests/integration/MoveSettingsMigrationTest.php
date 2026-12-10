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
    public function rolling_back_restores_the_passport_1_settings(): void
    {
        $this->database()->table('settings')->insert(['key' => 'fof-passport.app_id', 'value' => '3']);

        $migration = $this->migration();
        $migration['up']($this->database()->getSchemaBuilder());
        $migration['down']($this->database()->getSchemaBuilder());

        $this->assertSame('3', $this->settings()['fof-passport.app_id'] ?? null);
    }

    private function sorted(array $settings): array
    {
        ksort($settings);

        return $settings;
    }
}
