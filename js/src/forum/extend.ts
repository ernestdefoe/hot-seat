import Extend from 'flarum/common/extenders';
import Seat from './models/Seat';
import Remark from './models/Remark';
import Panelist from './models/Panelist';
import Award from './models/Award';
import { InviteNotification, UpdateNotification } from './components/HotSeatNotifications';

/* The declarative half of the forum: models, the two pages (lazy chunks, fetched when opened) and notifications. */
export default [
  new Extend.Store().add('hot-seats', Seat).add('hot-seat-remarks', Remark).add('hot-seat-panelists', Panelist).add('hot-seat-awards', Award),
  new Extend.Routes()
    .add('hot-seat.grill', '/hot-seat', () => import('./components/GrillPage'))
    .add('hot-seat.seat', '/hot-seat/:id', () => import('./components/SeatPage')),
  new Extend.Notification().add('hotSeatInvite', InviteNotification).add('hotSeatUpdate', UpdateNotification),
];
