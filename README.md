# Passport by FriendsOfFlarum

[![MIT license](https://img.shields.io/badge/license-MIT-blue.svg)](https://github.com/FriendsOfFlarum/passport/blob/2.x/LICENSE) [![Latest Stable Version](https://img.shields.io/packagist/v/fof/passport.svg)](https://packagist.org/packages/fof/passport) [![Total Downloads](https://img.shields.io/packagist/dt/fof/passport.svg)](https://packagist.org/packages/fof/passport)

Log in to Flarum with any OAuth 2 server, such as a Laravel app running [Laravel Passport](https://laravel.com/docs/passport).

Passport is a provider for [FoF OAuth](https://github.com/FriendsOfFlarum/oauth), which handles the log in and sign up flow, account linking, the OAuth-only mode and group assignment.

## Installation

```bash
composer require fof/passport
```

Enable **FoF OAuth** and **FoF Passport** in the admin panel.

## Configuration

Passport is configured with the other providers in the **FoF OAuth** settings: enable **Passport** and fill in its fields.

Setting | Example | Description
--- | --- | ---
Authorization URL | `https://example.com/oauth/authorize` | Required.
Token URL | `https://example.com/oauth/token` | Required.
User details URL | `https://example.com/api/user` | Required. Returns the logged in user as JSON. Default Laravel installs have an `/api/user` route protected by the `auth:api` guard.
Client ID | `1` | Required. The client ID you created in the OAuth server, e.g. with `php artisan passport:client`.
Client Secret | | Required.
Scopes | `read-user` | Optional, sent as written.
User ID field | `data.id` | Optional, default `id`. The value must be an integer or text other than 0. Dot notation reads nested fields; Auth0, for example, uses `sub`. Forum accounts are linked by this ID: changing the field on a live forum makes existing users sign up again, or links them to whichever account the new ID already belongs to.
Email field | | Optional, default `email`.
Email verified field | `email_verified_at` | Optional. A trusted email is confirmed on sign-up, logs users in to the existing forum account with the same address, and is used by FoF OAuth's email sync. Empty trusts no email: it is only suggested on the sign-up form, and users confirm it on the forum. With a field name, only an address whose field is `true`, `1`, `"true"`, `"yes"` or a date is trusted. `*` trusts every email from the server: use it only if the server confirms every address its users set, as anyone who can set an address there can log in to the forum account using it.
Username field | `nickname` | Optional, default `name`. Suggested as the username on the sign-up form.
Avatar URL field | `avatar` | Optional. Without it no avatar is imported. Only absolute `http(s)` URLs are used, and FoF OAuth's "disable avatars" setting still applies.
Log in button label | `Log in with Example` | Optional, default "Log In with Passport".
Log in button icon | `fas fa-key` | Optional, default `far fa-id-card`. Any [Font Awesome](https://fontawesome.com/search?ic=free) icon.

In the OAuth server, set the client's redirect URL to `<your forum URL>/auth/passport`, or you may get `invalid_client` errors.

## Upgrading from 1.x

- Passport now requires FoF OAuth. Enable FoF OAuth before running `php flarum migrate`: otherwise Flarum disables Passport for its missing dependency, and you need to enable FoF OAuth and then Passport again in the admin panel. Passport's settings move to the FoF OAuth settings when its migration runs, and Passport is enabled there if all its URLs, client ID and secret were set.
- Accounts already linked with Passport keep working, and the redirect URL stays `/auth/passport`.
- Logging in now happens in the same window instead of a popup.
- Emails are no longer trusted by default. 1.x trusted every email from the server; set the email verified field to your server's verified field, or to `*` to keep the 1.x behaviour. Until then, someone whose forum account isn't linked to Passport yet is asked to log in with their password and link Passport from their settings.
- FoF OAuth's "update email from provider" setting, on by default, applies to Passport: when a user's email on the server changes, logging in asks them to confirm the new address on the forum. With an email verified field, only verified addresses are synced.
- `FoF\Passport\Events\SendingResponse` is gone: listen to `FoF\OAuth\Events\OAuthLoginSuccessful` instead. `FoF\Passport\Events\ParsingResourceOwner` and `ResourceOwner::setFields()` still work; field names set in the admin take precedence over `setFields()`.
- `PassportProvider` takes its field names as a `fields` option and no longer reads the settings itself, and the `fof-passport.app_*` settings are gone.
- The forum attributes `fof-passport.loginTitle` and `fof-passport.loginIcon` are gone: the label and icon are in FoF OAuth's provider list (`label` and `icon`), and FoF OAuth renders the buttons.

## Links

- [Flarum Discuss post](https://discuss.flarum.org/d/5203)
- [Source code on GitHub](https://github.com/FriendsOfFlarum/passport)
- [Report an issue](https://github.com/FriendsOfFlarum/passport/issues)
- [Download via Packagist](https://packagist.org/packages/fof/passport)

An extension by [FriendsOfFlarum](https://github.com/FriendsOfFlarum)
