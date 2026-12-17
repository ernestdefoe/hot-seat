import app from 'flarum/admin/app';
import Extend from 'flarum/common/extenders';

const t = (key: string) => app.translator.trans(key);
const number = (setting: string, label: string, help: string, min: number, max: number, priority: number) =>
  [() => ({ setting, type: 'number', min, max, label: t(label), help: t(help) }), priority] as const;

/* Every setting and permission. The defaults live in extend.php (Extend\Settings), and the server holds each number
   inside its safe range whatever is typed here (Access\Rules). Consent and tap out have no setting at all. */
export default [
  new Extend.Admin()
    .setting(
      () => ({
        setting: 'ernestdefoe-hot-seat.kill_switch',
        type: 'boolean',
        label: t('ernestdefoe-hot-seat.admin.settings.kill_switch'),
        help: t('ernestdefoe-hot-seat.admin.settings.kill_switch_help'),
      }),
      100
    )
    .setting(
      ...number(
        'ernestdefoe-hot-seat.min_age_days',
        'ernestdefoe-hot-seat.admin.settings.min_age_days',
        'ernestdefoe-hot-seat.admin.settings.min_age_days_help',
        7,
        3650,
        90
      )
    )
    .setting(
      ...number(
        'ernestdefoe-hot-seat.min_posts',
        'ernestdefoe-hot-seat.admin.settings.min_posts',
        'ernestdefoe-hot-seat.admin.settings.min_posts_help',
        5,
        100000,
        85
      )
    )
    .setting(
      ...number(
        'ernestdefoe-hot-seat.clean_days',
        'ernestdefoe-hot-seat.admin.settings.clean_days',
        'ernestdefoe-hot-seat.admin.settings.clean_days_help',
        30,
        3650,
        80
      )
    )
    .setting(
      ...number(
        'ernestdefoe-hot-seat.guest_cooldown_days',
        'ernestdefoe-hot-seat.admin.settings.guest_cooldown_days',
        'ernestdefoe-hot-seat.admin.settings.guest_cooldown_days_help',
        14,
        3650,
        70
      )
    )
    .setting(
      ...number(
        'ernestdefoe-hot-seat.decline_cooldown_days',
        'ernestdefoe-hot-seat.admin.settings.decline_cooldown_days',
        'ernestdefoe-hot-seat.admin.settings.decline_cooldown_days_help',
        30,
        3650,
        65
      )
    )
    .setting(
      ...number(
        'ernestdefoe-hot-seat.heckle_minutes',
        'ernestdefoe-hot-seat.admin.settings.heckle_minutes',
        'ernestdefoe-hot-seat.admin.settings.heckle_minutes_help',
        1,
        1440,
        60
      )
    )
    .setting(
      ...number(
        'ernestdefoe-hot-seat.live_cap',
        'ernestdefoe-hot-seat.admin.settings.live_cap',
        'ernestdefoe-hot-seat.admin.settings.live_cap_help',
        1,
        10,
        55
      )
    )
    .setting(
      ...number(
        'ernestdefoe-hot-seat.report_threshold',
        'ernestdefoe-hot-seat.admin.settings.report_threshold',
        'ernestdefoe-hot-seat.admin.settings.report_threshold_help',
        2,
        50,
        50
      )
    )
    .setting(
      () => ({
        setting: 'ernestdefoe-hot-seat.hold_words',
        type: 'text',
        label: t('ernestdefoe-hot-seat.admin.settings.hold_words'),
        help: t('ernestdefoe-hot-seat.admin.settings.hold_words_help'),
      }),
      40
    )
    .setting(
      () => ({
        setting: 'ernestdefoe-hot-seat.rules_text',
        type: 'textarea',
        label: t('ernestdefoe-hot-seat.admin.settings.rules_text'),
        help: t('ernestdefoe-hot-seat.admin.settings.rules_text_help'),
      }),
      30
    )
    .permission(
      () => ({
        permission: 'ernestdefoe-hot-seat.view',
        icon: 'fas fa-fire',
        label: t('ernestdefoe-hot-seat.admin.permissions.view'),
        allowGuest: true,
      }),
      'view',
      50
    )
    .permission(
      () => ({ permission: 'ernestdefoe-hot-seat.takePart', icon: 'fas fa-fire', label: t('ernestdefoe-hot-seat.admin.permissions.take_part') }),
      'reply',
      50
    )
    .permission(
      () => ({ permission: 'ernestdefoe-hot-seat.heckle', icon: 'fas fa-fire', label: t('ernestdefoe-hot-seat.admin.permissions.heckle') }),
      'reply',
      49
    )
    .permission(
      () => ({ permission: 'ernestdefoe-hot-seat.host', icon: 'fas fa-fire', label: t('ernestdefoe-hot-seat.admin.permissions.host') }),
      'start',
      50
    )
    .permission(
      () => ({ permission: 'ernestdefoe-hot-seat.moderate', icon: 'fas fa-fire', label: t('ernestdefoe-hot-seat.admin.permissions.moderate') }),
      'moderate',
      50
    ),
];
