import app from 'flarum/forum/app';
import Page from 'flarum/common/components/Page';
import Button from 'flarum/common/components/Button';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import Avatar from 'flarum/common/components/Avatar';
import Link from 'flarum/common/components/Link';
import username from 'flarum/common/helpers/username';
import IndexSidebar from 'flarum/forum/components/IndexSidebar';
import PageStructure from 'flarum/forum/components/PageStructure';
import SeatRing from './SeatRing';
import StatusPill from './StatusPill';
import NogoList from './NogoList';
import RemarkItem from './RemarkItem';
import RemarkComposer from './RemarkComposer';
import InvitationForm from './InvitationForm';
import ControlsPanel from './ControlsPanel';
import TapOutModal from './TapOutModal';
import PanelInvite from './PanelInvite';
import { act, timeLeft } from '../util';
import type Mithril from 'mithril';
import type Seat from '../models/Seat';
import type Remark from '../models/Remark';

/** `/hot-seat/:id`: one Hot Seat at every step, shown by who is looking. */
export default class SeatPage extends Page {
  private seat: Seat | null = null;
  private remarks: Remark[] = [];
  private more = false;
  private missing = false;

  oninit(vnode: Mithril.Vnode) {
    super.oninit(vnode);
    this.load();
  }

  load(): void {
    const id = m.route.param('id');
    app.store
      // A Hot Seat the visitor can't see is a 404: the page says so in its own words, without core's red alert.
      .find<Seat>('hot-seats', id, {}, { errorHandler: (error: unknown) => Promise.reject(error) })
      .then((seat) => {
        this.seat = seat;
        app.setTitle(app.translator.trans('ernestdefoe-hot-seat.forum.seat.title', { name: (seat.guest() || null)?.displayName() }, true));
        return this.loadRemarks(0);
      })
      .catch(() => {
        this.missing = true;
      })
      .finally(() => m.redraw());
  }

  loadRemarks(offset: number): Promise<void> {
    if (!this.seat || ['invited', 'panel', 'declined', 'expired', 'cancelled'].includes(this.seat.status())) return Promise.resolve();

    return app.store.find<Remark[]>('hot-seat-remarks', { filter: { seat: this.seat.id()! }, page: { offset } }).then((remarks) => {
      this.remarks = offset ? [...this.remarks, ...remarks] : [...remarks];
      this.more = !!remarks.payload?.links?.next;
      m.redraw();
    });
  }

  refresh(): void {
    this.load();
  }

  view() {
    return (
      <PageStructure className="HotSeatPage" sidebar={() => <IndexSidebar />}>
        <Link className="HotSeatPage-back" href={app.route('hot-seat.grill')}>
          {app.translator.trans('ernestdefoe-hot-seat.forum.seat.back')}
        </Link>
        {this.missing ? (
          <p className="HotSeatGrill-empty">{app.translator.trans('ernestdefoe-hot-seat.forum.seat.missing')}</p>
        ) : this.seat ? (
          this.content(this.seat)
        ) : (
          <LoadingIndicator />
        )}
      </PageStructure>
    );
  }

  content(seat: Seat) {
    const viewer = seat.viewer();
    const status = seat.status();
    if (status === 'tapped_out' && viewer?.role !== 'guest' && viewer?.role !== 'staff' && !viewer?.runs) return this.ended();

    return [
      this.banner(seat),
      viewer?.role && status !== 'invited' ? <p className="HotSeatPage-as">{this.viewingAs(viewer.role)}</p> : null,
      status === 'invited' && viewer?.role === 'guest' ? <InvitationForm seat={seat} onchange={() => this.refresh()} /> : null,
      status === 'panel' && viewer?.panelState === 'invited' ? this.panelInvite(seat) : null,
      ['invited', 'panel'].includes(status) && !(status === 'invited' && viewer?.role === 'guest') ? this.waiting(seat) : null,
      ['declined', 'expired', 'cancelled'].includes(status) ? (
        <p className="HotSeatBox">{app.translator.trans('ernestdefoe-hot-seat.forum.seat.not_happening')}</p>
      ) : null,
      status === 'tapped_out' ? <p className="HotSeatBox">{app.translator.trans('ernestdefoe-hot-seat.forum.seat.tapped_out_note')}</p> : null,
      <NogoList nogos={seat.nogos() || []} />,
      viewer?.runs ? <ControlsPanel seat={seat} onchange={() => this.refresh()} ontapout={() => this.tapOut(seat)} /> : null,
      status === 'closed' ? this.awards(seat) : null,
      this.sections(seat),
      viewer?.canSet ? <RemarkComposer seat={seat} kind="set" onposted={() => this.refresh()} /> : null,
      viewer?.canLastWord ? <RemarkComposer seat={seat} kind="last_word" onposted={() => this.refresh()} /> : null,
      viewer?.canHeckle ? <RemarkComposer seat={seat} kind="heckle" onposted={() => this.loadRemarks(0)} /> : null,
      seat.onStage() && seat.paused() ? <p className="HotSeatBox">{app.translator.trans('ernestdefoe-hot-seat.forum.seat.paused_note')}</p> : null,
      status === 'closed' && viewer?.role === 'guest' ? this.wallChoice(seat) : null,
    ];
  }

  banner(seat: Seat) {
    const panel = seat.panel();
    const when =
      seat.status() === 'live'
        ? timeLeft(seat.liveEndsAt())
        : seat.status() === 'last_word'
          ? app.translator.trans('ernestdefoe-hot-seat.forum.seat.last_word_left', { time: timeLeft(seat.lastWordEndsAt()) }, true)
          : '';

    return (
      <header className="HotSeatBanner">
        <SeatRing user={seat.guest()} progress={seat.progress()} size="large" />
        <div className="HotSeatBanner-main">
          <div className="HotSeatBanner-status">
            <StatusPill seat={seat} /> {when}
          </div>
          <h1 className="HotSeatBanner-title">{app.translator.trans('ernestdefoe-hot-seat.forum.seat.title', { name: username(seat.guest()) })}</h1>
          {panel.length ? (
            <p className="HotSeatBanner-meta">
              {app.translator.trans('ernestdefoe-hot-seat.forum.seat.banner_meta', {
                host: username(seat.host() || null),
                panel: panel.map((user) => user.displayName()).join(', '),
                heat: seat.heat(),
              })}
            </p>
          ) : null}
        </div>
        {seat.viewer()?.canTapOut && seat.viewer()?.role === 'guest' && seat.status() !== 'invited' ? (
          <Button className="Button HotSeatBanner-tap" onclick={() => this.tapOut(seat)}>
            {app.translator.trans('ernestdefoe-hot-seat.forum.seat.tap_out')}
          </Button>
        ) : null}
      </header>
    );
  }

  viewingAs(role: string) {
    const lines: Record<string, any> = {
      guest: app.translator.trans('ernestdefoe-hot-seat.forum.seat.as_guest'),
      host: app.translator.trans('ernestdefoe-hot-seat.forum.seat.as_host'),
      panel: app.translator.trans('ernestdefoe-hot-seat.forum.seat.as_panel'),
      staff: app.translator.trans('ernestdefoe-hot-seat.forum.seat.as_staff'),
    };

    return lines[role] ?? null;
  }

  panelInvite(seat: Seat) {
    return <PanelInvite seat={seat} onchange={() => this.refresh()} />;
  }

  waiting(seat: Seat) {
    return (
      <p className="HotSeatBox">
        {seat.status() === 'invited'
          ? app.translator.trans('ernestdefoe-hot-seat.forum.seat.waiting_guest')
          : app.translator.trans('ernestdefoe-hot-seat.forum.seat.waiting_start', { date: dayjs(seat.startsAt()).format('llll') })}
      </p>
    );
  }

  sections(seat: Seat) {
    if (!this.remarks.length) return null;
    const by = (kind: string) => this.remarks.filter((r) => r.kind() === kind);
    const list = (remarks: Remark[]) =>
      remarks.map((remark) => <RemarkItem key={remark.id()} remark={remark} seat={seat} onchange={() => this.loadRemarks(0)} />);

    return (
      <div className="HotSeatStream">
        {by('set').length ? <div className="HotSeatStream-sets">{list(by('set'))}</div> : null}
        {by('last_word').length ? (
          <div>
            <h2 className="HotSeatStream-heading">{app.translator.trans('ernestdefoe-hot-seat.forum.seat.last_word_heading')}</h2>
            {list(by('last_word'))}
          </div>
        ) : null}
        {by('heckle').length ? (
          <div>
            <h2 className="HotSeatStream-heading">{app.translator.trans('ernestdefoe-hot-seat.forum.seat.heckles_heading')}</h2>
            {list(by('heckle'))}
          </div>
        ) : null}
        {this.more ? (
          <Button className="Button" onclick={() => this.loadRemarks(this.remarks.length)}>
            {app.translator.trans('ernestdefoe-hot-seat.forum.grill.load_more')}
          </Button>
        ) : null}
      </div>
    );
  }

  awards(seat: Seat) {
    const awards = (seat.awards() || []).filter(Boolean);
    if (!awards.length) return null;
    const names: Record<string, any> = {
      tongs: app.translator.trans('ernestdefoe-hot-seat.forum.awards.tongs'),
      thick_skin: app.translator.trans('ernestdefoe-hot-seat.forum.awards.thick_skin'),
      best_heckle: app.translator.trans('ernestdefoe-hot-seat.forum.awards.best_heckle'),
    };

    return (
      <section className="HotSeatAwards">
        {awards.map((award) => (
          <div className={`HotSeatAward HotSeatAward--${award!.kind()}`}>
            <span className="HotSeatAward-icon" aria-hidden="true">
              <i className="fas fa-trophy" />
            </span>
            <span>
              <b>{names[award!.kind()]}</b>
              <span className="HotSeatAward-who">
                <Avatar user={award!.user() || null} /> {username(award!.user() || null)}
              </span>
            </span>
          </div>
        ))}
      </section>
    );
  }

  wallChoice(seat: Seat) {
    const choice = seat.viewer()?.wallChoice;

    return (
      <section className="HotSeatBox">
        <h3>{app.translator.trans('ernestdefoe-hot-seat.forum.invite.wall_heading')}</h3>
        <div className="HotSeatSegment" role="radiogroup">
          {(['yes', 'no'] as const).map((value) => (
            <button
              type="button"
              role="radio"
              aria-checked={choice === value}
              className={choice === value ? 'is-on' : ''}
              onclick={() =>
                act('hot-seats', seat.id()!, 'wall', { choice: value })
                  .then(() => this.refresh())
                  .catch(() => {
                    // app.request already showed the error alert.
                  })
              }
            >
              {value === 'yes'
                ? app.translator.trans('ernestdefoe-hot-seat.forum.wall_choice.yes')
                : app.translator.trans('ernestdefoe-hot-seat.forum.wall_choice.retire')}
            </button>
          ))}
        </div>
      </section>
    );
  }

  ended() {
    return (
      <div className="HotSeatEnded">
        <h2>{app.translator.trans('ernestdefoe-hot-seat.forum.seat.ended_heading')}</h2>
      </div>
    );
  }

  tapOut(seat: Seat): void {
    app.modal.show(TapOutModal, { seat, ondone: () => this.refresh() });
  }
}
