import app from 'flarum/forum/app';
import Component, { type ComponentAttrs } from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import Avatar from 'flarum/common/components/Avatar';
import username from 'flarum/common/helpers/username';
import humanTime from 'flarum/common/helpers/humanTime';
import { act } from '../util';
import type Seat from '../models/Seat';
import type Panelist from '../models/Panelist';

interface Attrs extends ComponentAttrs {
  seat: Seat;
  onchange: () => void;
  ontapout: () => void;
}

interface LogLine {
  action: string;
  user: string | null;
  at: string;
}

/** Host and staff: pause, heckles on or off, remove a panelist, tap out for the guest of honor, and the log. */
export default class ControlsPanel extends Component<Attrs> {
  private log: LogLine[] | null = null;
  private busy = false;

  oninit(vnode: any) {
    super.oninit(vnode);
    this.loadLog();
  }

  view() {
    return (
      <section className="HotSeatBox HotSeatControls">
        <h3>{app.translator.trans('ernestdefoe-hot-seat.forum.controls.heading')}</h3>
        {this.buttons(this.attrs.seat)}
        {this.panel(this.attrs.seat)}
        {this.logList()}
      </section>
    );
  }

  buttons(seat: Seat) {
    return (
      <div className="HotSeatControls-buttons">
        {seat.onStage() ? (
          <Button
            className="Button"
            icon={seat.paused() ? 'fas fa-play' : 'fas fa-pause'}
            disabled={this.busy}
            onclick={() => this.run('pause', { paused: !seat.paused() })}
          >
            {seat.paused()
              ? app.translator.trans('ernestdefoe-hot-seat.forum.controls.resume')
              : app.translator.trans('ernestdefoe-hot-seat.forum.controls.pause')}
          </Button>
        ) : null}
        {!seat.over() ? (
          <Button className="Button" disabled={this.busy} onclick={() => this.run('heckles', { on: !seat.hecklesEnabled() })}>
            {seat.hecklesEnabled()
              ? app.translator.trans('ernestdefoe-hot-seat.forum.controls.heckles_off')
              : app.translator.trans('ernestdefoe-hot-seat.forum.controls.heckles_on')}
          </Button>
        ) : null}
        {seat.viewer()?.canTapOut && seat.viewer()?.role !== 'guest' ? (
          <Button className="Button Button--danger" onclick={() => this.attrs.ontapout()}>
            {app.translator.trans('ernestdefoe-hot-seat.forum.controls.tap_out')}
          </Button>
        ) : null}
      </div>
    );
  }

  panel(seat: Seat) {
    const panel = (seat.panelists() || []).filter((p): p is Panelist => !!p && ['accepted', 'invited'].includes(p.state()));
    if (!panel.length || seat.over()) return null;

    return (
      <ul className="HotSeatControls-panel">
        {panel.map((p) => (
          <li>
            <Avatar user={p.user() || null} /> {username(p.user() || null)}
            <span className="HotSeatControls-state">
              {p.state() === 'accepted'
                ? app.translator.trans('ernestdefoe-hot-seat.forum.controls.accepted')
                : app.translator.trans('ernestdefoe-hot-seat.forum.controls.waiting')}
            </span>
            <button
              type="button"
              className="HotSeatRemark-link"
              disabled={this.busy}
              onclick={() => this.run('remove-panelist', { userId: (p.user() || null)?.id() })}
            >
              {app.translator.trans('ernestdefoe-hot-seat.forum.controls.remove')}
            </button>
          </li>
        ))}
      </ul>
    );
  }

  logList() {
    if (!this.log || !this.log.length) return null;

    return (
      <details className="HotSeatControls-log">
        <summary>{app.translator.trans('ernestdefoe-hot-seat.forum.controls.log')}</summary>
        <ul>
          {this.log.map((line) => (
            <li>
              {humanTime(new Date(line.at))} · {line.user ?? app.translator.trans('ernestdefoe-hot-seat.forum.controls.log_auto')} ·{' '}
              {this.action(line.action)}
            </li>
          ))}
        </ul>
      </details>
    );
  }

  action(action: string): string {
    const t = (key: string) => app.translator.trans(key, {}, true);
    const lines: Record<string, string> = {
      created: t('ernestdefoe-hot-seat.forum.log.created'),
      accepted: t('ernestdefoe-hot-seat.forum.log.accepted'),
      declined: t('ernestdefoe-hot-seat.forum.log.declined'),
      panel_yes: t('ernestdefoe-hot-seat.forum.log.panel_yes'),
      panel_no: t('ernestdefoe-hot-seat.forum.log.panel_no'),
      live: t('ernestdefoe-hot-seat.forum.log.live'),
      last_word: t('ernestdefoe-hot-seat.forum.log.last_word'),
      closed: t('ernestdefoe-hot-seat.forum.log.closed'),
      cancelled: t('ernestdefoe-hot-seat.forum.log.cancelled'),
      expired: t('ernestdefoe-hot-seat.forum.log.expired'),
      tapped_out: t('ernestdefoe-hot-seat.forum.log.tapped_out'),
      paused: t('ernestdefoe-hot-seat.forum.log.paused'),
      resumed: t('ernestdefoe-hot-seat.forum.log.resumed'),
      heckles_on: t('ernestdefoe-hot-seat.forum.log.heckles_on'),
      heckles_off: t('ernestdefoe-hot-seat.forum.log.heckles_off'),
      removed: t('ernestdefoe-hot-seat.forum.log.removed'),
      held: t('ernestdefoe-hot-seat.forum.log.held'),
      approved: t('ernestdefoe-hot-seat.forum.log.approved'),
      sent_back: t('ernestdefoe-hot-seat.forum.log.sent_back'),
      hidden: t('ernestdefoe-hot-seat.forum.log.hidden'),
      restored: t('ernestdefoe-hot-seat.forum.log.restored'),
      auto_hidden: t('ernestdefoe-hot-seat.forum.log.auto_hidden'),
      on_wall: t('ernestdefoe-hot-seat.forum.log.on_wall'),
      off_wall: t('ernestdefoe-hot-seat.forum.log.off_wall'),
    };

    return lines[action] ?? action;
  }

  loadLog(): void {
    app
      .request<{ log: LogLine[] }>({ method: 'GET', url: `${app.forum.attribute('apiUrl')}/hot-seats/${this.attrs.seat.id()}/log` })
      .then((response) => (this.log = response.log))
      .catch(() => {
        // app.request already showed the error alert.
      })
      .finally(() => m.redraw());
  }

  run(action: string, attributes: Record<string, unknown>): void {
    this.busy = true;
    act('hot-seats', this.attrs.seat.id()!, action, attributes)
      .then(() => {
        this.attrs.onchange();
        this.loadLog();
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
