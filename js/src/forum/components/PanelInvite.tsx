import app from 'flarum/forum/app';
import Component, { type ComponentAttrs } from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import username from 'flarum/common/helpers/username';
import RulesBox from './RulesBox';
import { act } from '../util';
import type Seat from '../models/Seat';

interface Attrs extends ComponentAttrs {
  seat: Seat;
  onchange: () => void;
}

/** A panelist's answer: the rules, one tick, yes or no. */
export default class PanelInvite extends Component<Attrs> {
  private agree = false;
  private busy = false;

  view() {
    const seat = this.attrs.seat;

    return (
      <section className="HotSeatInvite">
        <h2>{app.translator.trans('ernestdefoe-hot-seat.forum.panel_invite.heading', { name: username(seat.guest()) })}</h2>
        <RulesBox />
        <label className="HotSeatCheck">
          <input type="checkbox" checked={this.agree} onchange={(e: Event) => (this.agree = (e.target as HTMLInputElement).checked)} />
          <span>{app.translator.trans('ernestdefoe-hot-seat.forum.panel_invite.agree')}</span>
        </label>
        <div className="HotSeatInvite-buttons">
          <Button className="Button" disabled={this.busy} onclick={() => this.answer(false)}>
            {app.translator.trans('ernestdefoe-hot-seat.forum.panel_invite.decline')}
          </Button>
          <Button className="Button Button--primary" disabled={!this.agree || this.busy} onclick={() => this.answer(true)}>
            {app.translator.trans('ernestdefoe-hot-seat.forum.panel_invite.accept')}
          </Button>
        </div>
      </section>
    );
  }

  answer(accept: boolean): void {
    this.busy = true;
    act('hot-seats', this.attrs.seat.id()!, 'panel', { accept, agree: this.agree })
      .then(() => this.attrs.onchange())
      .catch(() => {
        // app.request already showed the error alert.
      })
      .finally(() => {
        this.busy = false;
        m.redraw();
      });
  }
}
