# Hot Seat (ernestdefoe/hot-seat)

Flarum 2 extension, id `ernestdefoe-hot-seat`, namespace `ErnestDefoe\HotSeat\`.
Keep that exact case (capital D) in every psr-4 prefix and `namespace` line: listeners, container bindings and
Composer prefixes match class names letter for letter, and the CI's standards job fails `Ernestdefoe\`.

## What this extension is

Hot Seat: opt-in roast events (a guest of honor, a panel of 2 to 6, a host, crowd heckles, awards). Free MIT on
Flarum; a WoltLab port (com.ernestdefoe.wcf.hotseat, $14, Fun Pack) follows the Flarum release. Scope and the
decisions: Command Center notes `member-roasts-plan.md` (Ernest 2026-12-17: name Hot Seat; hosting is a permission,
default Moderators; panel sets approved by the host OR staff; Flarum first).

Decisions behind the code:
- Remarks (sets, heckles, last words) live in OUR tables (`hot_seat_remarks`), not as discussions/posts, so no other
  extension, search index or mail ever reads a held, hidden or tapped-out remark. Visibility is an allow-list
  (Access\Scope*), tested in PrivacyGateTest against core endpoints too.
- Every safeguard is enforced on the server at every step (SeatWriter, RemarkWriter, Moderation, Controls); the UI
  only hides buttons Api\Viewer says won't work. Each safeguard has a bypass test in SafeguardsTest.
- Settings are numbers with floors (Access\Rules); consent and tap out have no setting.
- Phases move by `hot-seat:tick` (every minute) or a queued CatchUp when the page is opened; every move is a
  conditional UPDATE on the old status.
- flarum/testing's request() ignores a path's query string: tests parse it (HotSeatTestCase::get).

## Workflow

- Work on a branch, push to Forgejo (origin); CI runs every lane (style, standards, PHPStan 8.3-8.5,
  MySQL, MariaDB, PostgreSQL, SQLite with and without a prefix, the JS build). Never open a PR; commit
  subjects `feat:` / `fix:`.
- Run the checks locally first: `composer test:unit`, `DB_DRIVER=sqlite composer test:setup && composer test:integration`
  (confirm the driver in `vendor/flarum/testing/src/integration/tmp/config.php`), `composer analyse:phpstan`,
  and in `js/`: `npm run check-typings && npm run format-check && npm run build`.
- Every new list endpoint gets a query-count test (`ErnestDefoe\FlarumDevKit\AssertsQueryCount`, see
  `tests/integration/api/ItemsQueryCountTest.php`): 1 vs 20 items, guest and admin.
- `screens.json` lists the pages the screenshot matrix captures; add every new page.
- Before the first release: the `ship-check` skill (N+1 pass, lean pass, security audit, the
  all-enabled dev check) and `pre-floxum`.
- Rules and traps: `~/claude-memory/rules.md` (UI checklist, server traps, shipping steps).
