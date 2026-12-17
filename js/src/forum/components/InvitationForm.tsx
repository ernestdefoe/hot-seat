import app from 'flarum/forum/app';
import Component, { type ComponentAttrs } from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import username from 'flarum/common/helpers/username';
import RulesBox from './RulesBox';
import { act } from '../util';
import type Seat from '../models/Seat';
import type User from 'flarum/common/models/User';

interface Attrs extends ComponentAttrs {
  seat: Seat;
  onchange: () => void;
}

/**
 * The guest of honor's answer. Nothing is shown to anyone until "I'm in"; "Not this time" needs no reason
 * and the host only hears that it isn't happening.
 */
export default class InvitationForm extends Component<Attrs> {
  private nogos: string[] = [];
  private draft = '';
  private heckles = true;
  private wall: 'yes' | 'ask' | 'no' = 'ask';
  private agree = false;
  private busy = false;

  view() {
    const seat = this.attrs.seat;
    const max = app.forum.attribute<{ nogoMax: number }>('hotSeatRules').nogoMax;
    const panel = (seat.panelists() || []).map((p) => p && p.user()).filter((user): user is User => !!user);

    return (
      <section className="HotSeatInvite">
        <h2>{app.translator.trans('ernestdefoe-hot-seat.forum.invite.heading', { name: username(seat.host() || null) })}</h2>
        <p className="HotSeatInvite-what">
          {app.translator.trans('ernestdefoe-hot-seat.forum.invite.what', {
            when: dayjs(seat.startsAt()).format('llll'),
            hours: seat.lengthHours(),
            panel: panel.map((user) => user.displayName()).join(', '),
          })}
        </p>
        <div className="HotSeatInvite-grid">
          <RulesBox />
          <div className="HotSeatBox">
            <h3>{app.translator.trans('ernestdefoe-hot-seat.forum.invite.nogo_heading')}</h3>
            <p className="HotSeatBox-help">{app.translator.trans('ernestdefoe-hot-seat.forum.invite.nogo_help')}</p>
            <div className="HotSeatNogo">
              {this.nogos.map((text, i) => (
                <span className="HotSeatNogo-item">
                  {text}
                  <Button
                    className="Button Button--icon Button--link"
                    icon="fas fa-times"
                    aria-label={app.translator.trans('ernestdefoe-hot-seat.forum.invite.nogo_remove', { topic: text }, true)}
                    onclick={() => this.nogos.splice(i, 1)}
                  />
                </span>
              ))}
            </div>
            {this.nogos.length < max ? (
              <form className="HotSeatInvite-add" onsubmit={(e: SubmitEvent) => this.addNogo(e)}>
                <input
                  className="FormControl"
                  maxlength={120}
                  value={this.draft}
                  aria-label={app.translator.trans('ernestdefoe-hot-seat.forum.invite.nogo_placeholder', {}, true)}
                  placeholder={app.translator.trans('ernestdefoe-hot-seat.forum.invite.nogo_placeholder', {}, true)}
                  oninput={(e: InputEvent) => (this.draft = (e.target as HTMLInputElement).value)}
                />
                <Button type="submit" className="Button" disabled={!this.draft.trim()}>
                  {app.translator.trans('ernestdefoe-hot-seat.forum.invite.nogo_add')}
                </Button>
              </form>
            ) : null}
          </div>
        </div>
        <div className="HotSeatBox">
          <h3>{app.translator.trans('ernestdefoe-hot-seat.forum.invite.heckles_heading')}</h3>
          {this.segment(
            [
              [true, app.translator.trans('ernestdefoe-hot-seat.forum.invite.heckles_on', {}, true)],
              [false, app.translator.trans('ernestdefoe-hot-seat.forum.invite.heckles_off', {}, true)],
            ],
            this.heckles,
            (v) => (this.heckles = v as boolean)
          )}
          <h3>{app.translator.trans('ernestdefoe-hot-seat.forum.invite.wall_heading')}</h3>
          {this.segment(
            [
              ['yes', app.translator.trans('ernestdefoe-hot-seat.forum.wall_choice.yes', {}, true)],
              ['ask', app.translator.trans('ernestdefoe-hot-seat.forum.wall_choice.ask', {}, true)],
              ['no', app.translator.trans('ernestdefoe-hot-seat.forum.wall_choice.no', {}, true)],
            ],
            this.wall,
            (v) => (this.wall = v as 'yes' | 'ask' | 'no')
          )}
          <label className="HotSeatCheck">
            <input type="checkbox" checked={this.agree} onchange={(e: Event) => (this.agree = (e.target as HTMLInputElement).checked)} />
            <span>{app.translator.trans('ernestdefoe-hot-seat.forum.invite.agree')}</span>
          </label>
          <div className="HotSeatInvite-buttons">
            <Button className="Button" disabled={this.busy} onclick={() => this.answer(false)}>
              {app.translator.trans('ernestdefoe-hot-seat.forum.invite.decline')}
            </Button>
            <Button className="Button Button--primary" disabled={!this.agree || this.busy} onclick={() => this.answer(true)}>
              {app.translator.trans('ernestdefoe-hot-seat.forum.invite.accept')}
            </Button>
          </div>
        </div>
      </section>
    );
  }

  segment(options: [string | boolean, string][], current: string | boolean, set: (value: string | boolean) => void) {
    return (
      <div className="HotSeatSegment" role="radiogroup">
        {options.map(([value, label]) => (
          <button type="button" role="radio" aria-checked={current === value} className={current === value ? 'is-on' : ''} onclick={() => set(value)}>
            {label}
          </button>
        ))}
      </div>
    );
  }

  addNogo(e: SubmitEvent): void {
    e.preventDefault();
    const text = this.draft.trim();
    if (text) this.nogos.push(text);
    this.draft = '';
  }

  answer(accept: boolean): void {
    this.busy = true;
    act('hot-seats', this.attrs.seat.id()!, 'respond', {
      accept,
      agree: this.agree,
      nogos: this.nogos,
      hecklesEnabled: this.heckles,
      wallChoice: this.wall,
    })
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
