import app from 'flarum/forum/app';
import Component, { type ComponentAttrs } from 'flarum/common/Component';
import Link from 'flarum/common/components/Link';
import Avatar from 'flarum/common/components/Avatar';
import username from 'flarum/common/helpers/username';
import SeatRing from './SeatRing';
import StatusPill from './StatusPill';
import { timeLeft } from '../util';
import type Seat from '../models/Seat';

interface Attrs extends ComponentAttrs {
  seat: Seat;
  maxHeat: number;
}

/** One row on the Grill: the guest of honor in their ring, the panel, the time left and the heat. */
export default class SeatCard extends Component<Attrs> {
  view() {
    const { seat, maxHeat } = this.attrs;
    const panel = seat.panel();

    return (
      <Link className="HotSeatCard" href={app.route('hot-seat.seat', { id: seat.id() })}>
        <SeatRing user={seat.guest()} progress={seat.progress()} />
        <span className="HotSeatCard-main">
          <span className="HotSeatCard-title">
            {app.translator.trans('ernestdefoe-hot-seat.forum.seat.title', { name: username(seat.guest()) })} <StatusPill seat={seat} />
          </span>
          <span className="HotSeatCard-meta">{this.meta(seat, panel.length)}</span>
          <span className="HotSeatCard-panel">
            {panel.map((user) => (
              <Avatar user={user} />
            ))}
          </span>
        </span>
        <span className="HotSeatCard-heat">
          <span className="HotSeatHeat-label">
            <span>{app.translator.trans('ernestdefoe-hot-seat.forum.seat.heat')}</span>
            <b>{seat.heat()}</b>
          </span>
          <span className="HotSeatHeat-track">
            <i style={{ width: `${maxHeat > 0 ? Math.round((seat.heat() / maxHeat) * 100) : 0}%` }} />
          </span>
        </span>
      </Link>
    );
  }

  meta(seat: Seat, panelCount: number) {
    const status = seat.status();
    const when =
      status === 'live'
        ? timeLeft(seat.liveEndsAt())
        : status === 'last_word'
          ? app.translator.trans('ernestdefoe-hot-seat.forum.seat.last_word_left', { time: timeLeft(seat.lastWordEndsAt()) }, true)
          : status === 'closed'
            ? app.translator.trans(
                'ernestdefoe-hot-seat.forum.seat.closed_on',
                { date: dayjs(seat.endedAt() || seat.lastWordEndsAt()).format('ll') },
                true
              )
            : app.translator.trans('ernestdefoe-hot-seat.forum.seat.starts_on', { date: dayjs(seat.startsAt()).format('lll') }, true);

    return app.translator.trans('ernestdefoe-hot-seat.forum.seat.meta', { when, count: panelCount });
  }
}
