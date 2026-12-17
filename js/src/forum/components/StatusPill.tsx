import app from 'flarum/forum/app';
import Component, { type ComponentAttrs } from 'flarum/common/Component';
import type Seat from '../models/Seat';

/** Live, Last word, Paused, Starts soon, Closed, Ended. */
export default class StatusPill extends Component<ComponentAttrs & { seat: Seat }> {
  view() {
    const seat = this.attrs.seat;
    const status = seat.status();
    if (seat.paused() && seat.onStage()) {
      return <span className="HotSeatPill HotSeatPill--held">{app.translator.trans('ernestdefoe-hot-seat.forum.status.paused')}</span>;
    }
    const labels: Record<string, string> = {
      invited: app.translator.trans('ernestdefoe-hot-seat.forum.status.invited', {}, true),
      panel: app.translator.trans('ernestdefoe-hot-seat.forum.status.panel', {}, true),
      live: app.translator.trans('ernestdefoe-hot-seat.forum.status.live', {}, true),
      last_word: app.translator.trans('ernestdefoe-hot-seat.forum.status.last_word', {}, true),
      closed: app.translator.trans('ernestdefoe-hot-seat.forum.status.closed', {}, true),
    };
    const label = labels[status] ?? app.translator.trans('ernestdefoe-hot-seat.forum.status.ended', {}, true);

    return <span className={`HotSeatPill HotSeatPill--${status === 'live' ? 'live' : 'quiet'}`}>{label}</span>;
  }
}
