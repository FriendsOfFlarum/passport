<?php

/*
 * This file is part of fof/passport.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use Illuminate\Database\Schema\Builder;

/**
 * Passport is a fof/oauth provider from 2.0, so its settings move to fof/oauth's keys for the provider.
 */
$keys = [
    'app_auth_url'     => 'authorize_url',
    'app_token_url'    => 'token_url',
    'app_user_url'     => 'user_url',
    'app_id'           => 'client_id',
    'app_secret'       => 'client_secret',
    'app_oauth_scopes' => 'scopes',
    'button_title'     => 'button_title',
    'button_icon'      => 'button_icon',
];

return [
    'up' => function (Builder $schema) use ($keys) {
        $settings = $schema->getConnection()->table('settings');

        foreach ($keys as $old => $new) {
            $value = $settings->clone()->where('key', "fof-passport.$old")->value('value');

            if ($value !== null && !$settings->clone()->where('key', "fof-oauth.passport.$new")->exists()) {
                $settings->clone()->insert(['key' => "fof-oauth.passport.$new", 'value' => $value]);
            }

            $settings->clone()->where('key', "fof-passport.$old")->delete();
        }

        // A forum that had passport set up keeps its log in button.
        $configured = $settings->clone()->where('key', 'fof-oauth.passport.client_id')->where('value', '!=', '')->exists();

        if ($configured && !$settings->clone()->where('key', 'fof-oauth.passport')->exists()) {
            $settings->clone()->insert(['key' => 'fof-oauth.passport', 'value' => '1']);
        }
    },

    'down' => function (Builder $schema) use ($keys) {
        $settings = $schema->getConnection()->table('settings');

        foreach ($keys as $old => $new) {
            $value = $settings->clone()->where('key', "fof-oauth.passport.$new")->value('value');

            if ($value !== null && !$settings->clone()->where('key', "fof-passport.$old")->exists()) {
                $settings->clone()->insert(['key' => "fof-passport.$old", 'value' => $value]);
            }
        }
    },
];
