import app from 'flarum/forum/app';
import Component, { type ComponentAttrs } from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import NogoList from './NogoList';
import type Seat from '../models/Seat';

interface Attrs extends ComponentAttrs {
  seat: Seat;
  kind: 'set' | 'heckle' | 'last_word';
  onposted: () => void;
}

/** Plain text, a character count, the no-go list above it and, for heckles, the cool-down. */
export default class RemarkComposer extends Component<Attrs> {
  private text = '';
  private busy = false;
  private wait = 0;
  private timer: number | undefined;

  oninit(vnode: any) {
    super.oninit(vnode);
    this.startWait(this.attrs.kind === 'heckle' ? this.attrs.seat.viewer()?.heckleWait || 0 : 0);
  }

  onremove() {
    window.clearInterval(this.timer);
  }

  view() {
    const { seat, kind } = this.attrs;
    const rules = app.forum.attribute<{ heckleMax: number; setMax: number; heckle_minutes: number }>('hotSeatRules');
    const max = kind === 'heckle' ? rules.heckleMax : rules.setMax;
    const placeholders = {
      set: app.translator.trans('ernestdefoe-hot-seat.forum.composer.set_placeholder', {}, true),
      heckle: app.translator.trans('ernestdefoe-hot-seat.forum.composer.heckle_placeholder', { max }, true),
      last_word: app.translator.trans('ernestdefoe-hot-seat.forum.composer.last_word_placeholder', {}, true),
    };
    const note =
      kind === 'set'
        ? app.translator.trans('ernestdefoe-hot-seat.forum.composer.set_note')
        : kind === 'heckle'
          ? this.wait > 0
            ? app.translator.trans('ernestdefoe-hot-seat.forum.composer.wait', { seconds: this.wait })
            : app.translator.trans('ernestdefoe-hot-seat.forum.composer.heckle_note', { count: rules.heckle_minutes })
          : app.translator.trans('ernestdefoe-hot-seat.forum.composer.last_word_note');

    return (
      <form className={`HotSeatComposer HotSeatComposer--${kind}`} onsubmit={(e: SubmitEvent) => this.submit(e)}>
        <NogoList nogos={seat.nogos() || []} />
        <textarea
          className="FormControl"
          rows={kind === 'heckle' ? 2 : 5}
          maxlength={max}
          value={this.text}
          aria-label={placeholders[kind]}
          placeholder={placeholders[kind]}
          oninput={(e: InputEvent) => (this.text = (e.target as HTMLTextAreaElement).value)}
        />
        <div className="HotSeatComposer-row">
          <span className="HotSeatComposer-note">
            {note} <span className="HotSeatComposer-count">{max - this.text.length}</span>
          </span>
          <Button type="submit" className="Button Button--primary" loading={this.busy} disabled={!this.text.trim() || this.wait > 0}>
            {kind === 'set'
              ? app.translator.trans('ernestdefoe-hot-seat.forum.composer.set_submit')
              : kind === 'heckle'
                ? app.translator.trans('ernestdefoe-hot-seat.forum.composer.heckle_submit')
                : app.translator.trans('ernestdefoe-hot-seat.forum.composer.last_word_submit')}
          </Button>
        </div>
      </form>
    );
  }

  submit(e: SubmitEvent): void {
    e.preventDefault();
    this.busy = true;
    app.store
      .createRecord('hot-seat-remarks')
      .save({ kind: this.attrs.kind, content: this.text, relationships: { seat: this.attrs.seat } })
      .then(() => {
        this.text = '';
        if (this.attrs.kind === 'heckle') {
          this.startWait(app.forum.attribute<{ heckle_minutes: number }>('hotSeatRules').heckle_minutes * 60);
        }
        if (this.attrs.kind === 'set') app.alerts.show({ type: 'success' }, app.translator.trans('ernestdefoe-hot-seat.forum.composer.set_sent'));
        this.attrs.onposted();
      })
      .catch(() => {
        // app.request already showed the error alert (the server's own sentence, e.g. the cool-down).
      })
      .finally(() => {
        this.busy = false;
        m.redraw();
      });
  }

  startWait(seconds: number): void {
    window.clearInterval(this.timer);
    this.wait = seconds;
    if (seconds <= 0) return;
    this.timer = window.setInterval(() => {
      this.wait = Math.max(0, this.wait - 1);
      if (this.wait === 0) window.clearInterval(this.timer);
      m.redraw();
    }, 1000);
  }
}
