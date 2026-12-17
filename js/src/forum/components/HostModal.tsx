import app from 'flarum/forum/app';
import FormModal from 'flarum/common/components/FormModal';
import Button from 'flarum/common/components/Button';
import MemberPicker, { type Candidate } from './MemberPicker';
import { localInput } from '../util';
import type Mithril from 'mithril';

/**
 * The host's form: a guest of honor, a panel, a start time and a length. Nothing is public after it is
 * sent: the guest of honor gets a private invitation and decides.
 */
export default class HostModal extends FormModal {
  private guest: Candidate[] = [];
  private panel: Candidate[] = [];
  private startsAt = '';
  private hours = 48;

  oninit(vnode: Mithril.Vnode) {
    super.oninit(vnode);
    const start = new Date(Date.now() + 2 * 86400000);
    start.setHours(19, 0, 0, 0);
    this.startsAt = localInput(start);
  }

  className() {
    return 'HotSeatHostModal Modal--medium';
  }

  title() {
    return app.translator.trans('ernestdefoe-hot-seat.forum.host.title');
  }

  content() {
    const rules = app.forum.attribute<{ panelMin: number; panelMax: number; lengths: number[] }>('hotSeatRules');

    return (
      <div className="Modal-body">
        <p className="HotSeatHostModal-intro">{app.translator.trans('ernestdefoe-hot-seat.forum.host.intro')}</p>
        <div className="Form-group">
          <label>{app.translator.trans('ernestdefoe-hot-seat.forum.host.guest_label')}</label>
          <MemberPicker
            role="seat"
            chosen={this.guest}
            max={1}
            label={app.translator.trans('ernestdefoe-hot-seat.forum.host.guest_label', {}, true)}
            onchange={(chosen: Candidate[]) => {
              this.guest = chosen;
              this.panel = this.panel.filter((p) => !chosen.some((g) => g.id === p.id));
            }}
          />
        </div>
        <div className="Form-group">
          <label>{app.translator.trans('ernestdefoe-hot-seat.forum.host.panel_label', { min: rules.panelMin, max: rules.panelMax })}</label>
          <MemberPicker
            role="panel"
            guestId={this.guest[0]?.id ?? null}
            chosen={this.panel}
            max={rules.panelMax}
            label={app.translator.trans('ernestdefoe-hot-seat.forum.host.panel_label', { min: rules.panelMin, max: rules.panelMax }, true)}
            onchange={(chosen: Candidate[]) => (this.panel = chosen)}
          />
        </div>
        <div className="HotSeatHostModal-when">
          <div className="Form-group">
            <label for="hot-seat-starts">{app.translator.trans('ernestdefoe-hot-seat.forum.host.starts_label')}</label>
            <input
              id="hot-seat-starts"
              className="FormControl"
              type="datetime-local"
              value={this.startsAt}
              oninput={(e: InputEvent) => (this.startsAt = (e.target as HTMLInputElement).value)}
            />
          </div>
          <div className="Form-group">
            <label for="hot-seat-length">{app.translator.trans('ernestdefoe-hot-seat.forum.host.length_label')}</label>
            <select
              id="hot-seat-length"
              className="FormControl"
              value={String(this.hours)}
              onchange={(e: Event) => (this.hours = Number((e.target as HTMLSelectElement).value))}
            >
              {rules.lengths.map((hours) => (
                <option value={String(hours)}>{app.translator.trans('ernestdefoe-hot-seat.forum.host.hours', { count: hours }, true)}</option>
              ))}
            </select>
          </div>
        </div>
        <Button
          type="submit"
          className="Button Button--primary Button--block"
          loading={this.loading}
          disabled={!this.guest.length || this.panel.length < rules.panelMin}
        >
          {app.translator.trans('ernestdefoe-hot-seat.forum.host.submit')}
        </Button>
      </div>
    );
  }

  onsubmit(e: SubmitEvent): void {
    e.preventDefault();
    this.loading = true;
    app
      .request<{ id: number }>({
        method: 'POST',
        url: `${app.forum.attribute('apiUrl')}/hot-seats/start`,
        body: {
          data: {
            attributes: {
              guestId: this.guest[0]?.id,
              panelIds: this.panel.map((p) => p.id),
              startsAt: new Date(this.startsAt).toISOString(),
              lengthHours: this.hours,
            },
          },
        },
        errorHandler: this.onerror.bind(this),
      })
      .then((response) => {
        this.hide();
        m.route.set(app.route('hot-seat.seat', { id: response.id }));
      })
      .catch(() => {
        // onerror already showed the alert.
      })
      .finally(() => {
        this.loading = false;
        m.redraw();
      });
  }
}
