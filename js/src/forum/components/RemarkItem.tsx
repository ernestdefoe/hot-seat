import app from 'flarum/forum/app';
import Component, { type ComponentAttrs } from 'flarum/common/Component';
import Avatar from 'flarum/common/components/Avatar';
import Button from 'flarum/common/components/Button';
import Link from 'flarum/common/components/Link';
import username from 'flarum/common/helpers/username';
import humanTime from 'flarum/common/helpers/humanTime';
import { act } from '../util';
import type Remark from '../models/Remark';
import type Seat from '../models/Seat';
import type Mithril from 'mithril';

interface Attrs extends ComponentAttrs {
  remark: Remark;
  seat: Seat;
  onchange: () => void;
}

/** One set, heckle or last word, with what the viewer may do to it. Plain text: line breaks kept, nothing else. */
export default class RemarkItem extends Component<Attrs> {
  private busy = false;

  view() {
    const { remark, seat } = this.attrs;
    const user = remark.user();
    const status = remark.status();

    return (
      <article className={`HotSeatRemark HotSeatRemark--${remark.kind()} HotSeatRemark--${status}`}>
        <Avatar user={user || null} />
        <div className="HotSeatRemark-body">
          <header className="HotSeatRemark-head">
            {user ? <Link href={app.route.user(user)}>{username(user)}</Link> : username(null)}
            {this.label(remark)}
            <span className="HotSeatRemark-time">{humanTime(remark.createdAt())}</span>
          </header>
          {status === 'held' && seat.viewer()?.runs ? (
            <p className="HotSeatRemark-note">{app.translator.trans('ernestdefoe-hot-seat.forum.remark.held_note')}</p>
          ) : null}
          <p className="HotSeatRemark-text">{remark.content()}</p>
          <div className="HotSeatRemark-actions">{this.actions(remark, seat)}</div>
        </div>
      </article>
    );
  }

  label(remark: Remark) {
    const status = remark.status();
    if (status === 'held')
      return <span className="HotSeatPill HotSeatPill--held">{app.translator.trans('ernestdefoe-hot-seat.forum.remark.held')}</span>;
    if (status === 'hidden')
      return <span className="HotSeatPill HotSeatPill--held">{app.translator.trans('ernestdefoe-hot-seat.forum.remark.hidden')}</span>;
    if (status === 'rejected')
      return <span className="HotSeatPill HotSeatPill--quiet">{app.translator.trans('ernestdefoe-hot-seat.forum.remark.sent_back')}</span>;
    if (remark.kind() === 'set')
      return <span className="HotSeatPill HotSeatPill--quiet">{app.translator.trans('ernestdefoe-hot-seat.forum.remark.panel')}</span>;
    if (remark.kind() === 'last_word')
      return <span className="HotSeatPill HotSeatPill--quiet">{app.translator.trans('ernestdefoe-hot-seat.forum.remark.last_word')}</span>;

    return null;
  }

  actions(remark: Remark, seat: Seat) {
    const viewer = seat.viewer();
    const me = app.session.user;
    const mine = !!me && remark.user() === me;
    const status = remark.status();
    const items = [];

    if (status === 'visible') {
      items.push(
        <Button
          className={`Button HotSeatBurn${remark.burned() ? ' is-on' : ''}`}
          icon="fas fa-fire"
          aria-pressed={remark.burned()}
          disabled={!me || mine || !viewer?.canBurn || this.busy}
          onclick={() => this.run('burn', { on: !remark.burned() })}
        >
          {app.translator.trans('ernestdefoe-hot-seat.forum.remark.burn', { count: remark.burnCount() })}
        </Button>
      );
    }
    if (status === 'visible' && (viewer?.role === 'guest' || viewer?.runs)) {
      items.push(this.link('hide', app.translator.trans('ernestdefoe-hot-seat.forum.remark.hide')));
    }
    if (status === 'hidden' && (viewer?.runs || (viewer?.role === 'guest' && remark.hiddenReason() === 'guest'))) {
      items.push(this.link('restore', app.translator.trans('ernestdefoe-hot-seat.forum.remark.restore')));
    }
    if (status === 'visible' && !mine && viewer?.canReport && !remark.reported()) {
      items.push(this.link('report', app.translator.trans('ernestdefoe-hot-seat.forum.remark.report')));
    }
    if (status === 'visible' && remark.reported()) {
      items.push(<span className="HotSeatRemark-reported">{app.translator.trans('ernestdefoe-hot-seat.forum.remark.reported')}</span>);
    }
    if (status === 'held' && viewer?.runs && !seat.over()) {
      items.push(
        <Button className="Button Button--primary" disabled={this.busy} onclick={() => this.run('review', { approve: true })}>
          {app.translator.trans('ernestdefoe-hot-seat.forum.remark.approve')}
        </Button>,
        <Button className="Button" disabled={this.busy} onclick={() => this.run('review', { approve: false })}>
          {app.translator.trans('ernestdefoe-hot-seat.forum.remark.send_back')}
        </Button>
      );
    }

    return items;
  }

  link(action: string, label: Mithril.Children) {
    return (
      <button type="button" className="HotSeatRemark-link" disabled={this.busy} onclick={() => this.run(action)}>
        {label}
      </button>
    );
  }

  run(action: string, attributes: Record<string, unknown> = {}): void {
    this.busy = true;
    act('hot-seat-remarks', this.attrs.remark.id()!, action, attributes)
      .then(() => {
        if (action === 'hide') app.alerts.show({ type: 'success' }, app.translator.trans('ernestdefoe-hot-seat.forum.remark.hidden_alert'));
        if (action === 'report') app.alerts.show({ type: 'success' }, app.translator.trans('ernestdefoe-hot-seat.forum.remark.reported_alert'));
        this.attrs.onchange();
      })
      .catch(() => {
        // app.request already showed the error alert.
      })
      .finally(() => {
        this.busy = false;
        m.redraw();
      });
  }
}
