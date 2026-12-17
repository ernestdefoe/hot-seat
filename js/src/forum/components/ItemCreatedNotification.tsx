import app from 'flarum/forum/app';
import Notification from 'flarum/forum/components/Notification';
import username from 'flarum/common/helpers/username';
import type Item from '../models/Item';

/** "X added an item", linking to the items page. */
export default class ItemCreatedNotification extends Notification {
  icon() {
    return 'fas fa-cube';
  }

  href() {
    return app.route('ernestdefoe-hot-seat.items');
  }

  content() {
    return app.translator.trans('ernestdefoe-hot-seat.forum.notifications.item_created', {
      name: username(this.attrs.notification.fromUser()),
    });
  }

  excerpt() {
    const item = this.attrs.notification.subject() as Item | null | undefined;

    return item ? item.title() : null;
  }
}
