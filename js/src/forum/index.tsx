import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import LinkButton from 'flarum/common/components/LinkButton';
import Switch from 'flarum/common/components/Switch';
import type ItemList from 'flarum/common/utils/ItemList';
import type SettingsPage from 'flarum/forum/components/SettingsPage';
import type Mithril from 'mithril';

export { default as extend } from './extend';

app.initializers.add('ernestdefoe-hot-seat', () => {
  extend('flarum/forum/components/IndexSidebar', 'navItems', function (items: ItemList<Mithril.Children>) {
    if (!app.forum.attribute<boolean>('hotSeatCanView')) return;
    items.add(
      'hot-seat',
      // Active on a Hot Seat's own page too, so the phone header names the section.
      <LinkButton
        href={app.route('hot-seat.grill')}
        icon="fas fa-fire"
        active={['hot-seat.grill', 'hot-seat.seat'].includes(app.current.get('routeName'))}
      >
        {app.translator.trans('ernestdefoe-hot-seat.forum.nav.grill')}
      </LinkButton>,
      84
    );
  });

  extend(
    'flarum/forum/components/NotificationGrid',
    'notificationTypes',
    function (items: ItemList<{ name: string; icon: string; label: Mithril.Children }>) {
      items.add('hotSeatInvite', {
        name: 'hotSeatInvite',
        icon: 'fas fa-fire',
        label: app.translator.trans('ernestdefoe-hot-seat.forum.notifications.invite_preference'),
      });
      items.add('hotSeatUpdate', {
        name: 'hotSeatUpdate',
        icon: 'fas fa-fire',
        label: app.translator.trans('ernestdefoe-hot-seat.forum.notifications.update_preference'),
      });
    }
  );

  // "Never invite me": the server reads it before every invitation and keeps the member out of the picker.
  extend(
    'flarum/forum/components/SettingsPage',
    'privacyItems',
    function (this: SettingsPage & { hotSeatNeverLoading?: boolean }, items: ItemList<Mithril.Children>) {
      const user = this.user;
      if (!user) return;
      items.add(
        'hotSeatNever',
        <Switch
          state={!!user.preferences()?.hotSeatNever}
          loading={this.hotSeatNeverLoading}
          onchange={(value: boolean) => {
            this.hotSeatNeverLoading = true;
            user.savePreferences({ hotSeatNever: value }).finally(() => {
              this.hotSeatNeverLoading = false;
              m.redraw();
            });
          }}
        >
          {app.translator.trans('ernestdefoe-hot-seat.forum.settings.never_label')}
        </Switch>,
        50
      );
    }
  );
});
