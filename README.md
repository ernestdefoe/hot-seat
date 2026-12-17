# Hot-Seat

![License](https://img.shields.io/badge/license-MIT-blue.svg) [![Latest Stable Version](https://img.shields.io/packagist/v/ernestdefoe/hot-seat.svg)](https://packagist.org/packages/ernestdefoe/hot-seat)

A [Flarum 2](https://flarum.org) extension. _One sentence on what it does for a forum._

## What it does

- **Items.** Members keep a list of items on the Items page (`/items`, linked in the sidebar). Each shows its author and when it was added; its owner or an administrator can delete it.
- **Notifications.** Administrators are told when someone adds an item. Each member can turn that off in their notification settings.

## Install

```sh
composer require ernestdefoe/hot-seat
```

Then enable it in your admin panel under Extensions.

## Update

```sh
composer update ernestdefoe/hot-seat
php flarum migrate
php flarum cache:clear
```

## Settings

- **Longest item title**: the most characters a title may have (100 by default, up to 200).
- **Permissions**: who may add items (Members by default), on the Permissions page.

## Links

- [Support](https://ernestdefoe.online)
- [Packagist](https://packagist.org/packages/ernestdefoe/hot-seat)
- [Buy me a coffee](https://buymeacoffee.com/ernestdefoe)
