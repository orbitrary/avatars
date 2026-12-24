# Avatars web service

The public playground and image endpoint work immediately after installation. Account editing is enabled by configuring an OpenID Connect provider. The web service uses the [v2 artwork catalogue](Avatars.md#use-the-web-catalog-in-php).

## Get a PNG

Send a `GET` request to `/avatar.png` with exactly one identifier:

| Parameter | Value |
| --- | --- |
| `seed` | A nonempty, URL-encoded UTF-8 string of up to 256 bytes without ASCII control characters. Spaces and case affect the portrait. |
| `email_hash` | A 64-character lowercase hexadecimal SHA-256 digest of a trimmed and lowercased email address. |
| `size` | Optional integer from 32 to 768. Defaults to 256. The PNG is square. |

Use an opaque public ID for a seed. Use `email_hash` when the portrait should follow edits saved by the verified owner of that address. An address with no saved choices still gets a deterministic portrait. A digest of a known or guessable address can be computed by anyone, so use a separate public ID where linking the portrait to an email address is undesirable.

~~~html
<img src="https://avatars.orbitrary.app/avatar.png?seed=person-0042&amp;size=128" alt="Profile avatar" width="128" height="128">
~~~

To construct an email-linked URL in PHP:

~~~php
$digest = hash('sha256', strtolower(trim('person-0042@example.invalid')));
$url = 'https://avatars.orbitrary.app/avatar.png?email_hash=' . $digest . '&size=128';
~~~

`GET` returns `image/png`. `HEAD` returns response headers without the image. Send the previous `ETag` as `If-None-Match` to revalidate and receive `304 Not Modified` if the portrait is unchanged. The endpoint permits cross-origin embedding and anonymous CORS requests. Invalid parameters return `400`. A rasterizer error returns `503`.

Seed responses can be reused by browsers and shared caches for 24 hours. Email-linked responses have a 60-second lifetime so callers see edits soon after saving. Keep the full query string in cache keys and honor the response cache headers.

## Run locally

Install PHP 8.2 or newer with PDO SQLite and OpenSSL, Composer and the [resvg command-line executable](https://github.com/linebender/resvg/releases). Use resvg 0.51.0 to match CI. Install it on your `PATH` or set `AVATAR_RESVG_BINARY` to its absolute path.

~~~sh
composer install
symfony serve --no-tls --port=8000
~~~

Open `http://127.0.0.1:8000/`. To exercise an encoded seed:

~~~sh
curl -G --data-urlencode 'seed=Moon base / 42' --data 'size=128' \
  http://127.0.0.1:8000/avatar.png -o /tmp/comet-avatar.png
~~~

The command saves the downloaded response to your local temporary directory. The server uses pipes for image conversion and retains the output only in its expiring PNG cache.

## Enable email-linked accounts

Register a confidential OpenID Connect web client with your identity provider. The provider needs discovery, Authorization Code flow with S256 PKCE, RS256-signed ID tokens and the `openid email` scopes. It must assert `email_verified: true` for the email address. The service accepts the verified claims from the ID token or from the same subject's UserInfo response. Supported token endpoint authentication methods are `client_secret_basic` and `client_secret_post`.

Register the exact production callback `https://avatars.orbitrary.app/login/callback`. For local SSO tests register a separate development client with `http://127.0.0.1:8000/login/callback` if your provider allows loopback HTTP. Keep the settings in environment variables or the ignored `.env.local` file.

| Variable | Value |
| --- | --- |
| `OIDC_ISSUER` | Exact HTTPS issuer from the provider. |
| `OIDC_CLIENT_ID` | Registered client ID. |
| `OIDC_CLIENT_SECRET` | Confidential client secret. |
| `OIDC_REDIRECT_URI` | Registered callback. |

All four values are required to enable sign-in. After sign-in, a user can preview, save and reset the appearance at `/account`. The same public email-linked URL follows saved selections. The service stores only catalogue selections indexed by a keyed digest in SQLite. Signing out ends the local session.

## Deploy to avatars.orbitrary.app

1. Install PHP 8.2 or newer with PDO SQLite and OpenSSL, Composer and resvg. Allow PHP to launch the local resvg process through `proc_open`.
2. Set `APP_ENV=prod`, `APP_DEBUG=0` and a long random `APP_SECRET` in the deployment environment. Keep the same secret across releases. It is also used to address existing saved preferences and must be available when restoring a database backup.
3. Use `public/` as the web document root. Serve existing static files there and route other requests to `public/index.php` through PHP-FPM or an equivalent PHP web server. The default `AVATAR_PUBLIC_URL` is `https://avatars.orbitrary.app`. Set it to the public origin for a different host.
4. Configure HTTPS and pass the deployment variables to PHP-FPM and to the console. The application user needs write access to Symfony's `var/` directory and the SQLite directory. The default database path is `var/storage/avatar-preferences.sqlite`. Set `AVATAR_DB_PATH` to a persistent absolute file path outside the document root when using replaceable releases.
5. Install the locked production dependencies, validate the container and warm the cache under the deployment identity:

   ~~~sh
   composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
   php bin/console lint:container --resolve-env-vars
   php bin/console cache:warmup
   ~~~

6. Smoke-test a seed PNG over HTTPS and, once OIDC is configured, sign in with a verified test account. Save a choice, fetch the same public email-linked URL again after its cache lifetime, and reset the choice.

Generated PNGs are disposable entries in `avatar.png_cache` with a 24-hour server-side lifetime. Schedule `php bin/console cache:pool:prune` to remove expired filesystem entries. Clear `avatar.png_cache` after replacing the rasterizer if pixel output changes. Back up the preferences database and deployment secret. Keep request query strings out of routine access logs where possible, including on proxies and the CDN. Apply the hosting platform's request limits to `/avatar.png` before exposing it to public traffic.

## Run the checks

~~~sh
composer check
php bin/console lint:container
php bin/console lint:twig templates
~~~

`composer check` compares the 250 legacy SVG references and runs PHPUnit, PHPStan at level 8, and PHP_CodeSniffer with PSR-12 for the web and catalogue code. The PNG tests use resvg. OIDC tests use synthetic claims and a mocked provider. GitHub Actions also audits the locked dependency tree.
