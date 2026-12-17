import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';

/** The house rules: the admin's own text, one rule per line, or ours. */
export default class RulesBox extends Component {
  view() {
    const custom = (app.forum.attribute<{ text: string }>('hotSeatRules').text || '')
      .split('\n')
      .map((line) => line.trim())
      .filter(Boolean);
    const rules = custom.length
      ? custom
      : [
          app.translator.trans('ernestdefoe-hot-seat.forum.rules.habits', {}, true),
          app.translator.trans('ernestdefoe-hot-seat.forum.rules.private', {}, true),
          app.translator.trans('ernestdefoe-hot-seat.forum.rules.tomorrow', {}, true),
          app.translator.trans('ernestdefoe-hot-seat.forum.rules.tap_out', {}, true),
        ];

    return (
      <div className="HotSeatBox HotSeatRules">
        <h3>{app.translator.trans('ernestdefoe-hot-seat.forum.rules.heading')}</h3>
        <ul>
          {rules.map((rule) => (
            <li>{rule}</li>
          ))}
        </ul>
      </div>
    );
  }
}
