import Model from 'flarum/common/Model';
import type User from 'flarum/common/models/User';
import type Panelist from './Panelist';
import type Award from './Award';

export type SeatStatus = 'invited' | 'declined' | 'expired' | 'panel' | 'live' | 'last_word' | 'closed' | 'tapped_out' | 'cancelled';

/** What the actor can do here, from Api\Viewer (single Hot Seat only). */
export interface SeatViewer {
  role: 'guest' | 'host' | 'panel' | 'staff' | null;
  panelState: string | null;
  runs: boolean;
  canTapOut: boolean;
  canSet: boolean;
  canHeckle: boolean;
  heckleWait: number;
  canLastWord: boolean;
  canReport: boolean;
  canBurn: boolean;
  wallChoice: 'yes' | 'ask' | 'no' | null;
}

/** A Hot Seat, as Api\SeatResource serializes it. */
export default class Seat extends Model {
  status = Model.attribute<SeatStatus>('status');
  startsAt = Model.attribute<Date, string>('startsAt', Model.transformDate);
  liveEndsAt = Model.attribute<Date, string>('liveEndsAt', Model.transformDate);
  lastWordEndsAt = Model.attribute<Date, string>('lastWordEndsAt', Model.transformDate);
  lengthHours = Model.attribute<number>('lengthHours');
  hecklesEnabled = Model.attribute<boolean>('hecklesEnabled');
  onWall = Model.attribute<boolean>('onWall');
  heat = Model.attribute<number>('heat');
  paused = Model.attribute<boolean>('paused');
  endedAt = Model.attribute<Date | null, string | null>('endedAt', Model.transformDate);
  nogos = Model.attribute<string[] | undefined>('nogos');
  viewer = Model.attribute<SeatViewer | undefined>('viewer');

  guest = Model.hasOne<User>('guest');
  host = Model.hasOne<User | null>('host');
  panelists = Model.hasMany<Panelist>('panelists');
  awards = Model.hasMany<Award>('awards');

  /** On stage: live or the last word. */
  onStage(): boolean {
    return this.status() === 'live' || this.status() === 'last_word';
  }

  over(): boolean {
    return ['declined', 'expired', 'closed', 'tapped_out', 'cancelled'].includes(this.status());
  }

  /** Accepted panelists' members, in the order they were asked. */
  panel(): User[] {
    return (this.panelists() || [])
      .filter((p): p is Panelist => !!p && p.state() === 'accepted')
      .map((p) => p.user())
      .filter((u): u is User => !!u);
  }

  /** How far through its current phase it is, 0 to 1, for the ring around the guest of honor. */
  progress(now: number = Date.now()): number {
    const status = this.status();
    if (status === 'live') return this.fraction(this.startsAt(), this.liveEndsAt(), now);
    if (status === 'last_word') return this.fraction(this.liveEndsAt(), this.lastWordEndsAt(), now);

    return status === 'closed' ? 1 : 0;
  }

  private fraction(from: Date | undefined, to: Date | undefined, now: number): number {
    if (!from || !to) return 0;
    const span = to.getTime() - from.getTime();

    return span > 0 ? Math.min(1, Math.max(0, (now - from.getTime()) / span)) : 1;
  }
}
