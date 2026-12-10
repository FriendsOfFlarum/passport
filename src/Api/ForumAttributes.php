<?php

/*
 * This file is part of fof/passport.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Passport\Api;

use Flarum\Api\Schema;
use Flarum\Locale\TranslatorInterface;
use Flarum\Settings\SettingsRepositoryInterface;

class ForumAttributes
{
    public function __construct(
        protected TranslatorInterface $translator,
        protected SettingsRepositoryInterface $settings
    ) {
    }

    public function __invoke(): array
    {
        return [
            Schema\Str::make('fof-passport.loginTitle')
                ->get(fn () => $this->settings->get('fof-passport.button_title') ?: $this->translator->trans('fof-passport.api.default-login-button-title')),
            Schema\Str::make('fof-passport.loginIcon')
                ->get(fn () => $this->settings->get('fof-passport.button_icon') ?: 'far fa-id-card'),
        ];
    }
}
