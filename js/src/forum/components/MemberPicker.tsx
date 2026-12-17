import app from 'flarum/forum/app';
import Component, { type ComponentAttrs } from 'flarum/common/Component';
import Avatar from 'flarum/common/components/Avatar';
import Button from 'flarum/common/components/Button';
import type Mithril from 'mithril';

export interface Candidate {
  id: number;
  username: string;
  displayName: string;
  avatarUrl: string | null;
}

interface Attrs extends ComponentAttrs {
  role: 'seat' | 'panel';
  guestId?: number | null;
  chosen: Candidate[];
  max: number;
  label: string;
  onchange: (chosen: Candidate[]) => void;
}

/**
 * Picks members the server says could be asked right now (Api\Candidates): members who turned on
 * "Never invite me", or who don't pass the trust bar or a cool-down, are never offered.
 */
export default class MemberPicker extends Component<Attrs> {
  private query = '';
  private results: Candidate[] = [];
  private searching = false;
  private timer: number | undefined;

  view() {
    const { chosen, max, label } = this.attrs;

    return (
      <div className="HotSeatPicker">
        <div className="HotSeatPicker-chosen">
          {chosen.map((person) => (
            <span className="HotSeatPicker-chip">
              {this.avatar(person)}
              <span>{person.displayName}</span>
              <Button
                className="Button Button--icon Button--link"
                icon="fas fa-times"
                aria-label={app.translator.trans('ernestdefoe-hot-seat.forum.host.remove_person', { name: person.displayName }, true)}
                onclick={() => this.attrs.onchange(chosen.filter((c) => c.id !== person.id))}
              />
            </span>
          ))}
        </div>
        {chosen.length < max ? (
          <input
            className="FormControl"
            type="search"
            aria-label={label}
            placeholder={app.translator.trans('ernestdefoe-hot-seat.forum.host.search_placeholder', {}, true)}
            value={this.query}
            oninput={(e: InputEvent) => this.search((e.target as HTMLInputElement).value)}
          />
        ) : null}
        {this.query.length >= 2 ? this.list() : null}
      </div>
    );
  }

  list(): Mithril.Children {
    const chosenIds = this.attrs.chosen.map((c) => c.id);
    const shown = this.results.filter((c) => !chosenIds.includes(c.id));
    if (!shown.length) {
      return <p className="HotSeatPicker-none">{this.searching ? '…' : app.translator.trans('ernestdefoe-hot-seat.forum.host.no_one')}</p>;
    }

    return (
      <ul className="HotSeatPicker-results">
        {shown.map((person) => (
          <li>
            <button type="button" onclick={() => this.pick(person)}>
              {this.avatar(person)} <span>{person.displayName}</span> <span className="HotSeatPicker-user">@{person.username}</span>
            </button>
          </li>
        ))}
      </ul>
    );
  }

  avatar(person: Candidate) {
    return person.avatarUrl ? (
      <img className="Avatar" src={person.avatarUrl} alt="" />
    ) : (
      <span className="Avatar">{person.displayName.charAt(0).toUpperCase()}</span>
    );
  }

  pick(person: Candidate): void {
    this.query = '';
    this.results = [];
    this.attrs.onchange([...this.attrs.chosen, person]);
  }

  search(value: string): void {
    this.query = value;
    window.clearTimeout(this.timer);
    if (value.trim().length < 2) {
      this.results = [];
      return;
    }
    this.searching = true;
    this.timer = window.setTimeout(() => {
      const filter: Record<string, string> = { q: value.trim(), role: this.attrs.role };
      if (this.attrs.guestId) filter.guest = String(this.attrs.guestId);
      app
        .request<{ users: Candidate[] }>({ method: 'GET', url: `${app.forum.attribute('apiUrl')}/hot-seats/candidates`, params: { filter } })
        .then((response) => {
          if (this.query === value) this.results = response.users;
        })
        .catch(() => {
          // app.request already showed the error alert.
        })
        .finally(() => {
          this.searching = false;
          m.redraw();
        });
    }, 250);
  }

  onremove() {
    window.clearTimeout(this.timer);
  }
}
