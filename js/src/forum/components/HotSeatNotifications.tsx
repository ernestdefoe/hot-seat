import app from 'flarum/forum/app';
import Notification from 'flarum/forum/components/Notification';
import username from 'flarum/common/helpers/username';
import type Seat from '../models/Seat';

function seatOf(notification: { subject(): unknown }): Seat | null {
  return (notification.subject() as Seat | null | undefined) || null;
}

/** The guest of honor's name, sent with the notice (the list doesn't include the Hot Seat's members). */
function guestName(notification: { content<T>(): T }): string {
  return (notification.content<{ name?: string }>() || {}).name || '';
}

/** A private invitation: to be the guest of honor, or to join a panel. */
export class InviteNotification extends Notification {
  icon() {
    return 'fas fa-fire';
  }

  href() {
    const seat = seatOf(this.attrs.notification);

    return seat ? app.route('hot-seat.seat', { id: seat.id() }) : app.route('hot-seat.grill');
  }

  content() {
    const data = this.attrs.notification.content<{ role?: string }>() || {};
    const name = guestName(this.attrs.notification);

    return data.role === 'panel'
      ? app.translator.trans('ernestdefoe-hot-seat.forum.notifications.panel_invite', { name })
      : app.translator.trans('ernestdefoe-hot-seat.forum.notifications.seat_invite', { name: username(this.attrs.notification.fromUser()) });
  }

  excerpt() {
    return null;
  }
}

/** Everything else, one short line each. */
export class UpdateNotification extends Notification {
  icon() {
    return 'fas fa-fire';
  }

  href() {
    const seat = seatOf(this.attrs.notification);

    return seat ? app.route('hot-seat.seat', { id: seat.id() }) : app.route('hot-seat.grill');
  }

  content() {
    const what = (this.attrs.notification.content<{ what?: string }>() || {}).what;
    const name = guestName(this.attrs.notification);
    const lines: Record<string, any> = {
      declined: app.translator.trans('ernestdefoe-hot-seat.forum.notifications.declined', { name }),
      expired: app.translator.trans('ernestdefoe-hot-seat.forum.notifications.expired', { name }),
      live: app.translator.trans('ernestdefoe-hot-seat.forum.notifications.live', { name }),
      cancelled: app.translator.trans('ernestdefoe-hot-seat.forum.notifications.cancelled', { name }),
      ended: app.translator.trans('ernestdefoe-hot-seat.forum.notifications.ended'),
      closed: app.translator.trans('ernestdefoe-hot-seat.forum.notifications.closed', { name }),
      set_held: app.translator.trans('ernestdefoe-hot-seat.forum.notifications.set_held', { name: username(this.attrs.notification.fromUser()) }),
      approved: app.translator.trans('ernestdefoe-hot-seat.forum.notifications.approved', { name }),
      sent_back: app.translator.trans('ernestdefoe-hot-seat.forum.notifications.sent_back', { name }),
      wall_ask: app.translator.trans('ernestdefoe-hot-seat.forum.notifications.wall_ask'),
    };

    return lines[what || ''] ?? lines.ended;
  }

  excerpt() {
    return null;
  }
}
