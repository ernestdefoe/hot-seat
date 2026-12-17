import Model from 'flarum/common/Model';
import type User from 'flarum/common/models/User';

/** An item, as Api\ItemResource serializes it. */
export default class Item extends Model {
  title = Model.attribute<string>('title');
  createdAt = Model.attribute<Date, string>('createdAt', Model.transformDate);
  canDelete = Model.attribute<boolean>('canDelete');
  user = Model.hasOne<User | null>('user');
}
