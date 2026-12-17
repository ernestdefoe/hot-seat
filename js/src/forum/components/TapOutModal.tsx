import app from 'flarum/forum/app';
import Modal, { type IInternalModalAttrs } from 'flarum/common/components/Modal';
import Button from 'flarum/common/components/Button';
import { act } from '../util';
import type Seat from '../models/Seat';

interface Attrs extends IInternalModalAttrs {
  seat: Seat;
  ondone: () => void;
}

/** One confirm, no reason asked. */
export default class TapOutModal extends Modal<Attrs> {
  className() {
    return 'HotSeatTapOut Modal--small';
  }

  title() {
    return app.translator.trans('ernestdefoe-hot-seat.forum.tap_out.title');
  }

  content() {
    const guest = this.attrs.seat.viewer()?.role === 'guest';

    return (
      <div className="Modal-body">
        <p>
          {guest
            ? app.translator.trans('ernestdefoe-hot-seat.forum.tap_out.body_guest')
            : app.translator.trans('ernestdefoe-hot-seat.forum.tap_out.body_staff')}
        </p>
        <div className="HotSeatTapOut-buttons">
          <Button className="Button" onclick={() => this.hide()}>
            {app.translator.trans('ernestdefoe-hot-seat.forum.tap_out.keep')}
          </Button>
          <Button className="Button Button--primary" loading={this.loading} onclick={() => this.confirm()}>
            {app.translator.trans('ernestdefoe-hot-seat.forum.tap_out.confirm')}
          </Button>
        </div>
      </div>
    );
  }

  confirm(): void {
    this.loading = true;
    act('hot-seats', this.attrs.seat.id()!, 'tap-out')
      .then(() => {
        this.hide();
        this.attrs.ondone();
      })
      .catch(() => {
        // app.request already showed the error alert.
      })
      .finally(() => {
        this.loading = false;
        m.redraw();
      });
  }
}
