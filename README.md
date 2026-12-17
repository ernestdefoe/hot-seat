# Hot Seat

![License](https://img.shields.io/badge/license-MIT-blue.svg) [![Latest Stable Version](https://img.shields.io/packagist/v/ernestdefoe/hot-seat.svg)](https://packagist.org/packages/ernestdefoe/hot-seat)

Opt-in roast events for [Flarum 2](https://flarum.org): one member in the Hot Seat, a small panel roasting them, the crowd heckling, and the guest of honor getting the last word. Consent, tap out and moderation are built in, not bolted on.

![The Grill](https://raw.githubusercontent.com/ernestdefoe/hot-seat/main/screenshots/grill.png)

## What it does

- **The Grill** (`/hot-seat`, linked in the sidebar): every Hot Seat on stage, sorted Live now, Hottest, Newest or Closing soon. Each guest of honor sits in a ring that fills as the time runs, with the panel and a heat bar.
- **Hosting.** A host picks a guest of honor, a panel of 2 to 6, a start time and a length (24, 48 or 72 hours). The picker only lists members who could say yes right now.
- **The invitation is private.** The guest of honor reads the house rules, writes a no-go list of topics nobody may touch, turns heckles on or off, chooses whether it may stay on the Ember Wall afterward, and presses **I'm in**, or **Not this time** with no reason asked. Nothing is public until they say yes.
- **Live.** Each panelist sends one set, which waits for the host or staff before anyone sees it. The crowd heckles (280 characters, one every 2 minutes). Everyone can **Burn** what lands; burns are the heat.
- **The last word.** 24 hours where only the guest of honor posts.
- **Awards** when it closes: **Golden Tongs** (the most-burned set), **Thick Skin** (the guest of honor) and **Best Heckle**.
- **The Ember Wall**: closed Hot Seats their guests of honor chose to keep. They can take one down at any time.

## Safeguards (all on by default)

- **Opt-in only.** The guest of honor must say yes and tick "I want this". Members can turn on **Never invite me to a Hot Seat** in their privacy settings; they never appear in the host's picker, and the server refuses them.
- **Tap out.** One button, one confirm, at any step. It ends the Hot Seat for everyone, hides everything said from members, gives no awards and never counts against the guest of honor.
- **Held and reportable posts.** Panel sets wait for approval. Any remark can be reported as **Crosses a line**: enough reports from trusted members hide it until staff look. The guest of honor can hide anything in their own Hot Seat, quietly.
- **Tone rules** on every invitation and above every composer, with the guest of honor's no-go list. Optional hold words send a heckle for review instead of posting it.
- **No new or low-trust members**: account age, post count and a recent-suspension window apply to the guest of honor, the panel and hecklers, checked on the server at every step.
- **Cool-downs**: between Hot Seats for the same member, before a host may ask again after a no, between heckles, a cap on Hot Seats at once, and panelists can't roast the same member twice in a week.
- **Staff controls**: approve or send back sets, pause posting, turn heckles off, remove a panelist, tap out for the guest of honor, a log of every action, and a forum-wide pause.
- **Private by design.** Everything said lives in Hot Seat's own tables behind allow-list visibility, so search, other extensions and emails never see a held, hidden or tapped-out remark.

## Install

```sh
composer require ernestdefoe/hot-seat
```

Then enable it in your admin panel under Extensions. Hot Seats open and close on time through Flarum's scheduler (`php flarum schedule:run` every minute); without it, they catch up when someone opens them.

## Update

```sh
composer update ernestdefoe/hot-seat
php flarum migrate
php flarum cache:clear
```

## Settings

- **Permissions**: who sees Hot Seats (Members), who can be invited and heckle (Members), who hosts (Moderators) and who moderates every Hot Seat (Moderators).
- **Trust bar**: account age (30 days), posts (25), no suspension in the last 90 days.
- **Cool-downs**: 60 days between Hot Seats for one member, 30 days before a host asks again after a no, 2 minutes between heckles, 2 Hot Seats at once.
- **Reports that hide a remark** (3), **hold words**, **house rules** text, and **Pause Hot Seat everywhere**.

Every number has a floor the forum won't go below.

## Links

- [Support](https://ernestdefoe.online)
- [Packagist](https://packagist.org/packages/ernestdefoe/hot-seat)
- [Buy me a coffee](https://buymeacoffee.com/ernestdefoe)
