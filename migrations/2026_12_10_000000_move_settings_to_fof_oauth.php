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
        $required = ['authorize_url', 'token_url', 'user_url', 'client_id', 'client_secret'];
        $configured = $settings->clone()
            ->whereIn('key', array_map(fn ($key) => "fof-oauth.passport.$key", $required))
            ->where('value', '!=', '')
            ->count() === count($required);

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

            $settings->clone()->where('key', "fof-oauth.passport.$new")->delete();
        }

        // Without its settings, an enabled provider would only show a broken log in button.
        $settings->clone()->where('key', 'fof-oauth.passport')->delete();
    },
];
