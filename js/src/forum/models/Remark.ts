import Model from 'flarum/common/Model';
import type User from 'flarum/common/models/User';
import type Seat from './Seat';

/** A set, heckle or last word, as Api\RemarkResource serializes it. */
export default class Remark extends Model {
  kind = Model.attribute<'set' | 'heckle' | 'last_word'>('kind');
  content = Model.attribute<string>('content');
  status = Model.attribute<'held' | 'visible' | 'hidden' | 'rejected'>('status');
  hiddenReason = Model.attribute<string | null | undefined>('hiddenReason');
  burnCount = Model.attribute<number>('burnCount');
  burned = Model.attribute<boolean>('burned');
  reported = Model.attribute<boolean>('reported');
  createdAt = Model.attribute<Date, string>('createdAt', Model.transformDate);
  editedAt = Model.attribute<Date | null, string | null>('editedAt', Model.transformDate);
  user = Model.hasOne<User | null>('user');
  seat = Model.hasOne<Seat>('seat');
}
