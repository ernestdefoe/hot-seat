import Model from 'flarum/common/Model';
import type User from 'flarum/common/models/User';

/** tongs, thick_skin or best_heckle. */
export default class Award extends Model {
  kind = Model.attribute<'tongs' | 'thick_skin' | 'best_heckle'>('kind');
  user = Model.hasOne<User>('user');
}
