import app from 'flarum/forum/app';
import Page from 'flarum/common/components/Page';
import Button from 'flarum/common/components/Button';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import IndexSidebar from 'flarum/forum/components/IndexSidebar';
import PageStructure from 'flarum/forum/components/PageStructure';
import SeatCard from './SeatCard';
import type Mithril from 'mithril';
import type Seat from '../models/Seat';

type Tab = 'live' | 'hottest' | 'newest' | 'closing' | 'wall' | 'mine';

const QUERIES: Record<Tab, { filter?: Record<string, string>; sort?: string }> = {
  live: { filter: { tab: 'stage' }, sort: 'liveEndsAt' },
  hottest: { filter: { tab: 'stage' }, sort: '-heat' },
  newest: { sort: '-startsAt' },
  closing: { filter: { tab: 'stage' }, sort: 'liveEndsAt' },
  wall: { filter: { tab: 'wall' }, sort: '-heat' },
  mine: { filter: { tab: 'mine' }, sort: '-startsAt' },
};

/** `/hot-seat`: the Grill (every Hot Seat on stage) and the Ember Wall. */
export default class GrillPage extends Page {
  private tab: Tab = 'live';
  private seats: Seat[] = [];
  private loading = true;
  private more = false;

  oninit(vnode: Mithril.Vnode) {
    super.oninit(vnode);
    const asked = m.route.param('tab') as Tab | undefined;
    this.tab = asked && asked in QUERIES ? asked : 'live';
    app.setTitle(app.translator.trans('ernestdefoe-hot-seat.forum.grill.title', {}, true));
    this.load(0);
  }

  load(offset: number): void {
    this.loading = true;
    if (offset === 0) this.seats = [];
    const { filter, sort } = QUERIES[this.tab];
    app.store
      .find<Seat[]>('hot-seats', { filter, sort, page: { offset } })
      .then((seats) => {
        this.seats = [...this.seats, ...seats];
        this.more = !!seats.payload?.links?.next;
      })
      .catch(() => {
        // app.request already showed the error alert.
      })
      .finally(() => {
        this.loading = false;
        m.redraw();
      });
  }

  view() {
    const tabs: Tab[] = app.session.user
      ? ['live', 'hottest', 'newest', 'closing', 'wall', 'mine']
      : ['live', 'hottest', 'newest', 'closing', 'wall'];

    return (
      <PageStructure className="HotSeatGrill" sidebar={() => <IndexSidebar />}>
        <div className="HotSeatGrill-head">
          <div>
            <h1 className="HotSeatGrill-title">
              {this.tab === 'wall'
                ? app.translator.trans('ernestdefoe-hot-seat.forum.wall.title')
                : app.translator.trans('ernestdefoe-hot-seat.forum.grill.title')}
            </h1>
            <p className="HotSeatGrill-intro">
              {this.tab === 'wall'
                ? app.translator.trans('ernestdefoe-hot-seat.forum.wall.intro')
                : app.translator.trans('ernestdefoe-hot-seat.forum.grill.intro')}
            </p>
          </div>
          {app.forum.attribute<boolean>('hotSeatCanHost') ? (
            <Button className="Button Button--primary HotSeatGrill-host" icon="fas fa-fire" onclick={() => this.host()}>
              {app.translator.trans('ernestdefoe-hot-seat.forum.grill.host_button')}
            </Button>
          ) : null}
        </div>
        <div className="HotSeatChips" role="tablist">
          {tabs.map((tab) => (
            <button
              type="button"
              role="tab"
              aria-selected={this.tab === tab}
              className={`HotSeatChip${this.tab === tab ? ' is-on' : ''}`}
              onclick={() => this.switchTo(tab)}
            >
              {this.tabLabel(tab)}
            </button>
          ))}
        </div>
        {this.list()}
        {this.loading ? <LoadingIndicator /> : null}
        {this.more && !this.loading ? (
          <Button className="Button HotSeatGrill-more" onclick={() => this.load(this.seats.length)}>
            {app.translator.trans('ernestdefoe-hot-seat.forum.grill.load_more')}
          </Button>
        ) : null}
      </PageStructure>
    );
  }

  list() {
    if (this.seats.length === 0) {
      return this.loading ? null : <p className="HotSeatGrill-empty">{app.translator.trans('ernestdefoe-hot-seat.forum.grill.empty')}</p>;
    }
    const maxHeat = Math.max(1, ...this.seats.map((seat) => seat.heat()));

    return (
      <div className="HotSeatGrill-list">
        {this.seats.map((seat) => (
          <SeatCard key={seat.id()} seat={seat} maxHeat={maxHeat} />
        ))}
      </div>
    );
  }

  tabLabel(tab: Tab) {
    const labels: Record<Tab, string> = {
      live: app.translator.trans('ernestdefoe-hot-seat.forum.grill.tab_live', {}, true),
      hottest: app.translator.trans('ernestdefoe-hot-seat.forum.grill.tab_hottest', {}, true),
      newest: app.translator.trans('ernestdefoe-hot-seat.forum.grill.tab_newest', {}, true),
      closing: app.translator.trans('ernestdefoe-hot-seat.forum.grill.tab_closing', {}, true),
      wall: app.translator.trans('ernestdefoe-hot-seat.forum.grill.tab_wall', {}, true),
      mine: app.translator.trans('ernestdefoe-hot-seat.forum.grill.tab_mine', {}, true),
    };

    return labels[tab];
  }

  switchTo(tab: Tab): void {
    if (tab === this.tab) return;
    this.tab = tab;
    // Kept in the address so it can be shared, without re-creating the page.
    window.history.replaceState(window.history.state, '', app.route('hot-seat.grill', tab === 'live' ? {} : { tab }));
    this.load(0);
  }

  host(): void {
    import('./HostModal').then(({ default: HostModal }) => app.modal.show(HostModal));
  }
}
