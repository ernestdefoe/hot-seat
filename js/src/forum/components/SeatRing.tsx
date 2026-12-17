import Component, { type ComponentAttrs } from 'flarum/common/Component';
import Avatar from 'flarum/common/components/Avatar';
import type User from 'flarum/common/models/User';

interface Attrs extends ComponentAttrs {
  user: User | null | undefined;
  progress: number;
  size?: 'small' | 'large';
}

/** The guest of honor's avatar inside a ring that fills as the time runs. */
export default class SeatRing extends Component<Attrs> {
  view() {
    const { user, progress, size = 'small' } = this.attrs;
    const length = 2 * Math.PI * 30;

    return (
      <span className={`HotSeatRing HotSeatRing--${size}`}>
        <Avatar user={user || null} />
        {progress > 0 ? (
          <svg viewBox="0 0 66 66" aria-hidden="true">
            <circle className="HotSeatRing-track" cx="33" cy="33" r="30" />
            <circle
              className="HotSeatRing-fill"
              cx="33"
              cy="33"
              r="30"
              stroke-dasharray={`${length * progress} ${length}`}
              transform="rotate(-90 33 33)"
            />
          </svg>
        ) : null}
      </span>
    );
  }
}
