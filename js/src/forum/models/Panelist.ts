import Model from 'flarum/common/Model';
import type User from 'flarum/common/models/User';

/** A member asked onto a panel: invited, accepted, declined, removed (or pending, seen by the host). */
export default class Panelist extends Model {
  state = Model.attribute<string>('state');
  user = Model.hasOne<User>('user');
}
