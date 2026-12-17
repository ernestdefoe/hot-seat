import app from 'flarum/forum/app';
import Component, { type ComponentAttrs } from 'flarum/common/Component';

/** "Off limits:" and the guest of honor's topics, above every composer and at the top of the page. */
export default class NogoList extends Component<ComponentAttrs & { nogos: string[] }> {
  view() {
    if (!this.attrs.nogos.length) return null;

    return (
      <div className="HotSeatOffLimits">
        <b>{app.translator.trans('ernestdefoe-hot-seat.forum.seat.off_limits')}</b>
        {this.attrs.nogos.map((text) => (
          <span className="HotSeatNogo-item">{text}</span>
        ))}
      </div>
    );
  }
}
