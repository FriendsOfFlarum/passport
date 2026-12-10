import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import LogInButtons from 'flarum/forum/components/LogInButtons';
import LogInButton from 'flarum/forum/components/LogInButton';

import type Mithril from 'mithril';
import type ItemList from 'flarum/common/utils/ItemList';

app.initializers.add('fof-passport', () => {
  extend(LogInButtons.prototype, 'items', function (items: ItemList<Mithril.Children>) {
    items.add(
      'fof-passport',
      <LogInButton className="Button LogInButton--passport" icon={app.forum.attribute('fof-passport.loginIcon')} path="/auth/passport">
        {app.forum.attribute('fof-passport.loginTitle')}
      </LogInButton>
    );
  });
});
