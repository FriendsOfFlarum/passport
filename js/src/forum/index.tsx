import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import LogInButtons from 'flarum/forum/components/LogInButtons';
import LogInButton from 'flarum/forum/components/LogInButton';
import classList from 'flarum/common/utils/classList';

import type Mithril from 'mithril';
import type ItemList from 'flarum/common/utils/ItemList';

app.initializers.add('fof-passport', () => {
  // fof/oauth labels every provider's button from its translations; passport's label is a setting.
  extend(LogInButtons.prototype, 'items', function (items: ItemList<Mithril.Children>) {
    const title = app.forum.attribute<string | null>('fof-passport.buttonTitle');

    if (!title || !items.has('passport')) return;

    const provider = app.forum.attribute<{ name: string; icon: string }[] | null>('fof-oauth')?.find((provider) => provider?.name === 'passport');

    items.setContent(
      'passport',
      <div className="LogInButtonContainer LogInButtonContainer--passport">
        <LogInButton
          className={classList('Button FoFLogInButton LogInButton--passport', app.forum.attribute<boolean>('fof-oauth.only_icons') && 'Button--icon')}
          icon={provider?.icon}
          path="/auth/passport"
        >
          {title}
        </LogInButton>
      </div>
    );
  });
});
