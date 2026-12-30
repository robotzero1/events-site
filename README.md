# events-site

The public website of a regional events listing in Spain, in Spanish and English: what's on by day, search, each event and Venue, the events in each town and of each kind, a form for anyone to suggest an event, and one to write to whoever runs the site.

It is plain PHP with Twig and builds every page on the server from a separate events API, which is not public. It is made to run on its own first and to become a WordPress plugin later. The design is in the issues, starting with the spec (#1).

## How it is built

- **The core** (`src/`, `templates/`, `lang/`) asks the API, keeps its answers for a while and turns them into HTML. It knows nothing of where it runs: the API, the cache and the log are interfaces (`Api\Api`, `Cache\Cache`, `Log`), and it gives back an `Answer` (a page's content and what goes in its head, or a redirect) for whatever runs it to send.
- **The standalone layer** (`standalone/`, `public/`) runs it on its own: curl for the API, files for the cache and the log, and the page frame. A WordPress plugin is to take its place, with WordPress's HTTP functions, transients and theme.
- **Addresses** (`Addresses`) are the same in both: the language first and the words in it, `/es/evento/{ref}` and `/en/event/{ref}`, a listing's filters named in its language too.
- **The API's answers are kept** (`Api\Asking`): Regions, Locations, Categories and Venue types for an hour, listings, events and Venues for five minutes, a Search never. Each is kept a day longer, and used when the API fails; with nothing kept, the page is a 503.
- **Every request to the API** carries the page's language and the visitor's own address (`X-Forwarded-For`), so that the API counts each visitor as themselves.
- **Twig escapes everything** it is given. What visitors and other websites wrote never goes into a page as HTML.
- **The look** is `assets/site.css`, all of it inside `.events-site` and laid out by the width of that box rather than the window's, so that a WordPress theme and the site leave each other alone. Its font, Source Serif 4, is served by the site itself (`assets/fonts/`, under the SIL Open Font License), so a page loads nothing from another website. The standalone site sends both from `/assets/`, a stylesheet's address carrying a fingerprint of its contents. The mockups it came from are in `docs/mockups/`.

## Running it

PHP 8.2 or newer with curl, and Composer.

```sh
composer install
php -d upload_max_filesize=6M -d post_max_size=8M -S 127.0.0.1:8090 -t public public/router.php
```

The two limits are for a poster sent with a Suggestion: PHP's own server would otherwise refuse one over 2 MB. On a server PHP-FPM reads them from `public/.user.ini`.

It asks the API at `http://127.0.0.1:8000/api` unless told otherwise. Its settings are in `config.php`, each one also given by the environment or by a `config.local.php` beside it, which git ignores:

| Setting | Environment | Means |
| --- | --- | --- |
| `api` | `EVENTS_API` | The API, up to and including `/api` |
| `api_connect_to` | `EVENTS_API_CONNECT_TO` | The address to connect to for the API's name (`127.0.0.1` on the server, where the API is asked by its name over HTTPS on the machine itself) |
| `site_url` | `EVENTS_SITE_URL` | Where the site answers, for the addresses given in full in a page's head |
| `secret` | `EVENTS_SITE_SECRET` | What signs the time a form was shown. Empty: one is made at random and kept in `var/secret` |
| `indexed` | `EVENTS_SITE_INDEXED` | Whether search engines may read the site. False (`0` in the environment) has `robots.txt` turn them all away |
| `var` | `EVENTS_SITE_VAR` | Where the cache, the compiled templates, the log (`log/site.log`) and the secret are kept |

Emptying `var/cache` forgets every answer kept.

## The server

In what follows `<site>` is the site's domain, `<api-host>` the API's, and `<name>` the first part of the site's domain.

The site runs at `<site>`, on the server the API is on. The API (`/api/`, `/storage/`, `/up`) and its admin panel (`/admin/`) stay at `<api-host>`, where the site was until it moved to a domain of its own. Every other address there is sent on to the same address at `<site>` (301).

- **It is in `/var/www/events-site`**, cloned from this repository and owned by `deploy`, and runs as a user of its own, `events-site`, in a PHP-FPM pool of its own (`deploy/php-fpm/events-site.conf`, installed as `/etc/php/8.4/fpm/pool.d/events-site.conf`), so that it cannot read the API's settings. Its `var/` (cache, log, secret) is the only thing it writes, and belongs to `events-site`.
- **Its settings** are `config.local.php` (from `deploy/config.local.php.example`): it asks the API by its own name over HTTPS but connects to `127.0.0.1`, which is the one address the API believes `X-Forwarded-For` from. Plain HTTP would not do: the server sends it on to HTTPS.
- **nginx** answers `<site>` by `deploy/nginx/<site>.conf`, copied to `/etc/nginx/sites-available/<site>` and linked from `sites-enabled`. It sends plain HTTP and `www.<site>` on to `https://<site>`, and gives every address there to the site by `deploy/nginx/events-site-pages.conf`, copied to `/etc/nginx/snippets/`. Requests may be 8 MB, for a poster. At `<api-host>`, `deploy/nginx/events-site.conf` (in `/etc/nginx/snippets/`, included in the server block of `/etc/nginx/sites-available/events` in place of the API's own `location /`) keeps the API's addresses and sends every other one to `<site>`. The file as it was before the site moved is kept as `/root/events-site.before-<name>`. After changing any of these: copy it again, `sudo nginx -t`, `sudo systemctl reload nginx`.
- **Visit statistics** are at `<api-host>/stats/`, behind a password (user `<name>`; the file is `/etc/nginx/stats.htpasswd`, on the server only). The site has a log of its own, `/var/log/nginx/<name>.access.log`, in which nginx shortens every visitor's address (`<site>.conf`), kept 14 days like the rest. Every hour `<name>-stats.timer` runs `<name>-stats` (`deploy/stats/`, installed in `/usr/local/bin` and `/etc/systemd/system`), which has GoAccess count it into `/var/lib/<name>-stats`, so the totals go back further than the log, and write `/var/www/stats/index.html`. To change the password: `printf '<name>:%s\n' "$(openssl passwd -apr1)" | sudo tee /etc/nginx/stats.htpasswd`.
- **HTTPS for the site** is a Let's Encrypt certificate for `<site>` and `www.<site>`, got by `sudo certbot certonly --nginx -d <site> -d www.<site>` and renewed by certbot as the API's is.
- **Bringing it up to date** with `main` is `events-site-deploy`, as `deploy`: it pulls, installs, forgets the answers kept and reloads PHP. The command is `deploy/events-site-deploy`; after changing it, install it with `sudo install -m 755 deploy/events-site-deploy /usr/local/bin/events-site-deploy`.

## Tests

```sh
vendor/bin/phpunit
```

They run on GitHub Actions at every push, on PHP 8.2 and 8.4. They never ask a real API: pages are given **saved answers** (`tests/answers/`), which were captured from the real API in its known test state and are never written by hand. Each question is listed in `tests/answers/questions.php`.

Two things need the API itself, which is in a private repository, checked out beside this one as `../Events` (or wherever `EVENTS_API_DIR` says) with its test database set up. `bin/with-local-api.php` fills that database with its known state, starts the API on port 8012, runs a command against it and stops it again:

```sh
# Capture the saved answers again, after a question is added or the API changes
php bin/with-local-api.php php bin/capture-answers.php

# Check that the saved answers are still how the API answers, before a deploy
php bin/with-local-api.php vendor/bin/phpunit --testsuite real
```

## Licence

MIT
