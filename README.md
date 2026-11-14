![Wirefence](art/banner.png)

# wirefence

<p align="center">
    <a href="https://github.com/edulazaro/wirefence/actions/workflows/tests.yml"><img src="https://github.com/edulazaro/wirefence/actions/workflows/tests.yml/badge.svg" alt="Tests"></a>
    <a href="https://packagist.org/packages/edulazaro/wirefence"><img src="https://img.shields.io/packagist/v/edulazaro/wirefence" alt="Latest Stable Version"></a>
    <a href="https://packagist.org/packages/edulazaro/wirefence"><img src="https://img.shields.io/packagist/dt/edulazaro/wirefence" alt="Total Downloads"></a>
    <a href="https://packagist.org/packages/edulazaro/wirefence"><img src="https://img.shields.io/packagist/php-v/edulazaro/wirefence" alt="PHP Version"></a>
    <a href="https://github.com/edulazaro/wirefence/blob/main/LICENSE"><img src="https://img.shields.io/packagist/l/edulazaro/wirefence" alt="License"></a>
</p>

A fence for Livewire applications. Bots probe every Livewire site they find by posting forged updates to its update endpoint: an array where a form sends text, a locked property, a property or method the component does not have, a file upload to a component that takes none. Each one used to reach your log as a 500, burying your real errors under pages of `Cannot assign array to property ... of type string`. wirefence answers them with a 400, writes one warning line and blocks the address from the whole application for a day.

Laravel 12 and 13 · Livewire 3.6.4 and up, and 4 · Volt included · no JavaScript · one table.

## Install

The package is auto-discovered, so installing it and migrating its table is all it takes.

```bash
composer require edulazaro/wirefence
php artisan migrate
```

It requires Livewire 3.6.4 or later on purpose: earlier versions carry CVE-2025-54068, the remote code execution these bots were looking for in the first place.

## What gives a request away

Each check looks at the request before Livewire assigns or calls anything, through Livewire's own hooks, so it behaves the same on Livewire 3 and 4. None of them can be tripped from a page:

| Signal | What arrived | Blocks after |
|---|---|---|
| `type_mismatch` | an array or object for a property typed `string`, `int`, `float` or `bool` (nullable or in a union of those) | 1 |
| `locked_property` | an update to a `#[Locked]` property | 1 |
| `unknown_property` | an update to a property the component does not have, or that is not public | 3 |
| `unknown_method` | a call to a method the component does not have, or that is not public | 3 |
| `upload_probe` | a call to upload a file to a component without `WithFileUploads`, or to any component when the application takes no files | 1 |

`unknown_property` and `unknown_method` take three strikes within ten minutes because a tab left open across a deploy that renamed a property or method can send the old name once or twice. Livewire's internal calls (`$refresh`, `$set`, `__dispatch`...) are never counted. Its upload calls (`_startUpload`, `_finishUpload`, `_uploadErrored`, `_removeUpload`) are internal only on a component that takes files, so on any other they count as `upload_probe`.

Text typed into a number field is a person's mistake, not a probe, and is left to Livewire. So is any `TypeError` your own component code raises.

## Applications that take no files

If no component in the application takes files, say so in the published config. It is not in the environment, because taking files is part of the application's code:

```php
'uploads' => false,
```

Every upload call then answers 404, as if Livewire had no uploads, and counts as `upload_probe`. Livewire's upload and preview routes answer 404 too, without a strike, since nothing about a request to them is forged.

## What happens then

Every tampered request is answered with a 400 and one `warning` line in the log, with the address, the signal, the component and the property or method.

Once an address reaches a signal's threshold it is blocked for 24 hours: every request it makes to the application, Livewire or not, gets a 403 from the last global middleware, after Laravel's trusted proxies have resolved the visitor's address and before sessions, the database or Livewire. A `ClientBlocked` event is dispatched, for a mail or a Slack message:

```php
Event::listen(\EduLazaro\Wirefence\Events\ClientBlocked::class, function ($event) {
    // $event->ip, ->signal, ->component, ->target, ->until, ->strikes
});
```

## Addresses it never blocks

Blocking the wrong address would lock out real users, so some are never blocked, only answered with the 400.

- Private and reserved addresses. Seeing one means the application does not see its visitors' real address, and blocking it would block everybody behind it. A warning in the log says so.
- The `allow` list, addresses or CIDR ranges.
- Cloudflare's own ranges, when the Cloudflare option is on.

wirefence trusts the address Laravel gives it, so configure [trusted proxies](https://laravel.com/docs/requests#configuring-trusted-proxies) if a proxy or load balancer sits in front. Behind Cloudflare without that, turn on `WIREFENCE_CLOUDFLARE=true`: a request coming from one of Cloudflare's ranges is then judged by its `CF-Connecting-IP` header, which nobody else can use to impersonate a visitor.

## Commands

Three commands cover what an administrator needs.

```bash
php artisan wirefence:list            # blocked right now (--all for the history)
php artisan wirefence:unblock 203.0.113.7
php artisan wirefence:prune           # delete old records now
```

## Storage

The cache answers "is this address blocked" on every request, so a visitor who is not costs one cache lookup and nothing else. The `wirefence_blocks` table is the record behind it: one row per address, with what gave it away the last time, how many times it has been blocked and until when. If the cache is cleared, a blocked bot gets one more try, and that try blocks it again.

An address is personal data, so rows whose block ended more than 30 days ago are deleted every day. That runs through Laravel's scheduler, so it needs `schedule:run` in your crontab; without it, run `wirefence:prune` by hand. Blocking works either way.

## Configuration

Every threshold and duration can be changed by publishing the config file.

```bash
php artisan vendor:publish --tag=wirefence-config
```

| Key | Default | |
|---|---|---|
| `enabled` | `true` (`WIREFENCE_ENABLED`) | off, Livewire behaves as without the package |
| `signals.*` | 1, 1, 3, 3, 1 | strikes before blocking; 0 turns a signal off |
| `window_minutes` | 10 | the window strikes are counted in |
| `uploads` | `true` | off, every upload call and Livewire's upload and preview routes answer 404 |
| `block_minutes` | 1440 | how long a block lasts |
| `status` / `blocked_status` | 400 / 403 | the answers |
| `keep_days` | 30 | days a record stays after its block ended; null keeps them |
| `allow` | `[]` | addresses or ranges never blocked |
| `cloudflare.enabled` | `false` (`WIREFENCE_CLOUDFLARE`) | judge Cloudflare's requests by `CF-Connecting-IP` |
| `cache_store` / `log_channel` | `null` | the application's defaults |

## A caveat for your components

A property typed `string` bound to something that sends an array, such as a `<select multiple>` or a group of checkboxes, is a bug in the component, and wirefence will take its requests for probes. Type such properties `array`. The same goes for a file input on a component without `WithFileUploads`, which Livewire already answers with a 500.

## Tests

The tests post to Livewire's real update endpoint with a real snapshot, forging only what a bot forges.

```bash
composer install
vendor/bin/phpunit
```

## Sponsors

wirefence is supported by the following sponsors. Thank you for keeping it growing:

<p>
  <a href="https://kenodo.com"><img src="art/logo-kenodo.png" width="24" alt="Kenodo"></a>&nbsp;<a href="https://kenodo.com">Kenodo</a>&nbsp;&nbsp;&nbsp;&nbsp;
  <a href="https://andorradev.com"><img src="art/logo-andorradev.png" width="24" alt="AndorraDev"></a>&nbsp;<a href="https://andorradev.com">AndorraDev</a>
</p>

## Author

Created by [Edu Lazaro](https://edulazaro.com)

## License

wirefence is open-sourced software licensed under the [MIT license](LICENSE).
