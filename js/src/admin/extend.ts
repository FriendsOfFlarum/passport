import Extend from 'flarum/common/extenders';
import app from 'flarum/admin/app';

export default [
  new Extend.Admin()
    .setting(() => ({
      label: app.translator.trans('fof-passport.admin.popup.field.app-auth-url'),
      setting: 'fof-passport.app_auth_url',
      type: 'text',
      placeholder: 'https://example.com/oauth/authorize',
    }))
    .setting(() => ({
      label: app.translator.trans('fof-passport.admin.popup.field.app-token-url'),
      setting: 'fof-passport.app_token_url',
      type: 'text',
      placeholder: 'https://example.com/oauth/token',
    }))
    .setting(() => ({
      label: app.translator.trans('fof-passport.admin.popup.field.app-user-url'),
      setting: 'fof-passport.app_user_url',
      type: 'text',
      placeholder: 'https://example.com/api/user',
    }))
    .setting(() => ({
      label: app.translator.trans('fof-passport.admin.popup.field.app-id'),
      setting: 'fof-passport.app_id',
      type: 'text',
      placeholder: '123',
    }))
    .setting(() => ({
      label: app.translator.trans('fof-passport.admin.popup.field.app-secret'),
      setting: 'fof-passport.app_secret',
      type: 'text',
      placeholder: 'abcdefghijABCDEFGHIJabcdefghijABCDEFGHIJ',
    }))
    .setting(() => ({
      label: app.translator.trans('fof-passport.admin.popup.field.app-scopes'),
      setting: 'fof-passport.app_oauth_scopes',
      type: 'text',
    }))
    .setting(() => ({
      label: app.translator.trans('fof-passport.admin.popup.field.button-title'),
      setting: 'fof-passport.button_title',
      type: 'text',
      placeholder: app.translator.trans('fof-passport.admin.popup.field.button-title-placeholder'),
    }))
    .setting(() => ({
      label: app.translator.trans('fof-passport.admin.popup.field.button-icon'),
      setting: 'fof-passport.button_icon',
      type: 'text',
      placeholder: 'far fa-id-card',
    })),
];
