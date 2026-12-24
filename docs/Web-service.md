# Avatars web service

The public playground and image endpoint work immediately after installation. Account editing is enabled by configuring an OpenID Connect provider. The PNG endpoint and the standalone SVG renderer use the same [artwork catalogue](Avatars.md).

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

`GET` returns `image/png`. `HEAD` returns response headers without rendering the image. Send the previous `ETag` as `If-None-Match` to revalidate and receive `304 Not Modified` if the portrait is unchanged. The endpoint permits cross-origin embedding and anonymous CORS requests. Invalid parameters return `400`. A rasterizer error returns `503` with `Retry-After: 30` and `Cache-Control: no-store`.

Seed responses can be reused by browsers and shared caches for 24 hours. Email-linked responses have a 60-second lifetime so callers see edits soon after saving. Keep the full query string in cache keys and honor the response cache headers.

## Run locally

Install PHP 8.2 or newer with PDO SQLite and OpenSSL, Composer and the [resvg command-line executable](https://github.com/linebender/resvg/releases). Use resvg 0.51.0 to match CI. Install it on your `PATH` or set `AVATAR_RESVG_BINARY` to its absolute path.

~~~sh
composer install
symfony serve --no-tls --port=8000
~~~

Open `http://127.0.0.1:8000/`. The playground can choose a fresh seed for you and gives you a URL for that result. To exercise an encoded seed:

~~~sh
curl -G --data-urlencode 'seed=Moon base / 42' --data 'size=128' \
  http://127.0.0.1:8000/avatar.png -o /tmp/comet-avatar.png
~~~

The command saves the downloaded response to your local temporary directory. The server uses pipes for image conversion and retains the output only in its expiring PNG cache.

## Check for updates

The generator shows the numeric version from `composer.json` in the footer. The first visit checks for newer releases. Click the version to check again. The result appears above the footer. Expand the release notes or follow the optional HTTPS download link to review a release. Installation is manual.

Use the environment or `.env.local` to change the defaults shipped in `.env`:

~~~dotenv
AVATAR_UPDATE_CHANNEL=dev
AVATAR_UPDATE_URL=https://docs.aavion.dev/versions.json
~~~

For this build the server appends `?check=Avatars__v0.1.1-dev` to the URL. The query contains only the project name, installed version and channel. The PNG endpoint and standalone generator work independently of the feed.

- Set `AVATAR_UPDATE_CHANNEL=stable` or leave the value empty to query `Avatars__v0.1.1` and read the stable release. The channel is independent of `APP_ENV`.
- Set `AVATAR_UPDATE_URL` to the new HTTPS endpoint without the `check` parameter when it is ready. An empty value disables checks. Use the same schema 1 format as Asterism. The feed must identify the project as `Avatars`.
- Automatic checks share a result for eight hours. Manual checks share a result for 30 seconds. On failure, the site keeps the last known release and retries automatically on the next visit after five minutes. An unknown project is a failed check.

Keep `composer.json` in the deployment. Set its numeric `version` for each release, refresh the lock file with `composer update --lock --no-install --no-scripts` and run `composer validate --strict --no-check-version`.

## Add a language

The website uses the browser's preferred supported language and falls back to English. Choosing a language in the header or visiting `/?lang=de` saves the choice in the `AVATAR_LANG` cookie for one year. The generator keeps the current seed and size when you switch languages. Public PNG URLs and cache keys are language independent.

Copy the English catalogue using a two- or three-letter lowercase language code and an optional uppercase region, such as `fr` or `pt_BR`.

~~~sh
cp translations/messages.en.yaml translations/messages.fr.yaml
~~~

Translate the values, including the language's own name in `language.name` (for example, `Français`). Keep keys, option IDs and placeholders such as `%size%` intact. The website discovers catalogues when Symfony builds the container. Clear the cache in the target environment after adding or editing a catalogue.

~~~sh
php bin/console cache:clear
php bin/console lint:yaml translations
php vendor/bin/phpunit tests/TranslationCatalogTest.php
~~~

## Enable email-linked accounts

Register a confidential OpenID Connect web client with your identity provider. The provider needs discovery, Authorization Code flow with S256 PKCE, ID tokens signed with RS256, ES256 or ES384, and the `openid email` scopes. By default, the email address must have `email_verified: true`. Avatars reads the address from the ID token or from the same subject's UserInfo response. Supported token endpoint authentication methods are `client_secret_basic` and `client_secret_post`.

Register the exact production callback `https://avatars.orbitrary.app/login/callback`. For local SSO tests register a separate development client with `http://127.0.0.1:8000/login/callback` if your provider allows loopback HTTP. Keep the settings in environment variables or the ignored `.env.local` file.

| Variable | Value |
| --- | --- |
| `OIDC_ISSUER` | Exact HTTPS issuer from the provider. |
| `OIDC_CLIENT_ID` | Registered client ID. |
| `OIDC_CLIENT_SECRET` | Confidential client secret. |
| `OIDC_REDIRECT_URI` | Registered callback. |
| `OIDC_REQUIRE_VERIFIED_EMAIL` | Defaults to `1`. Set it to `0` to accept a valid email address asserted by the configured provider when `email_verified` is absent or false. |

The issuer, client credentials and callback are required to enable sign-in. After sign-in, a user can preview, save and reset the appearance at `/account`. The same public email-linked URL follows saved selections. The service stores only catalogue selections indexed by a keyed digest in SQLite. Signing out ends the local session.

### Authentik

Create a confidential [OAuth2/OIDC provider](https://docs.goauthentik.io/add-secure-apps/providers/oauth2/) and link it to an application such as `avatars`. Use the generated client ID and secret, enable the authorization code grant, and register `https://avatars.orbitrary.app/login/callback` as a strict redirect URI.

- Use the per-application issuer mode. Copy the discovery document's `issuer` into `OIDC_ISSUER` exactly, including its trailing slash. For example, use `https://sso.example.invalid/application/o/avatars/` for the `avatars` app on that host. Its discovery URL ends in `/application/o/avatars/.well-known/openid-configuration`.
- Select a signing key and leave the encryption key unset. Authentik uses RS256 for RSA keys, ES256 for EC P-256 and ES384 for EC P-384. To reuse a TLS certificate, select its [certificate and private key pair](https://docs.goauthentik.io/sys-mgmt/certificates/#import-certificate-with-private-key) in Authentik. Avatars retrieves the public signing key from JWKS. Authentik supports S256 PKCE and advertises both supported client authentication methods. Avatars selects HTTP Basic when available.
- Assign the `openid` and `email` scopes. Starting with Authentik 2025.10, the default `email` mapping returns `email_verified: false`. Use Authentik's [verified-email mapping guide](https://docs.goauthentik.io/add-secure-apps/providers/oauth2/verify-email-address/) to replace it with a mapping that reflects verification of the user's current address. Avatars accepts the verified claims from the ID token or UserInfo, so Authentik's **Include claims in ID token** setting can be on or off.

For an existing account, the guide also describes adding a mandatory **Account Confirmation** email stage to a login flow after password and MFA validation. The flow sends the link to the address already on the account and records the confirmed address for the mapping.

For a deployment where only administrators control which addresses Authentik assigns to the users of this application, you can temporarily set `OIDC_REQUIRE_VERIFIED_EMAIL=0` in the deployment environment or `.env.local`. This accepts an address when verification is absent or false. Avatars still validates the ID token and keeps the address tied to the same subject. Restrict application access to the intended accounts before using this setting because the asserted address controls which avatar an account can edit.

On staging, check sign-in, save a choice, fetch the public PNG after its cache lifetime, then reset the choice and sign out. With the default verification setting, also check that an unverified test account is refused.

## Deploy to avatars.orbitrary.app

1. Install PHP 8.2 or newer with PDO SQLite and OpenSSL, Composer and resvg. Allow PHP to launch the local resvg process through `proc_open`.
2. Set `APP_ENV=prod`, `APP_DEBUG=0` and a long random `APP_SECRET` in the deployment environment. Keep the same secret across releases. It is also used to address existing saved preferences and must be available when restoring a database backup.
3. Use `public/` as the web document root. Serve existing static files there and route other requests to `public/index.php` through PHP-FPM or an equivalent PHP web server. The default `AVATAR_PUBLIC_URL` is `https://avatars.orbitrary.app`. Set it to the public origin for a different host.
4. Configure HTTPS and pass the deployment variables to PHP-FPM and to the console. The application user needs write access to Symfony's `var/` directory and the SQLite directory. The default database path is `var/storage/avatar-preferences.sqlite`. Set `AVATAR_DB_PATH` to a persistent absolute file path outside the document root when using replaceable releases.
5. Install the locked production dependencies, validate the container and rebuild the application cache under the deployment identity:

   ~~~sh
   composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
   php bin/console lint:container --resolve-env-vars
   php bin/console cache:clear
   ~~~

6. Smoke-test the renderer with a fresh seed over HTTPS. The command should report a 145 × 145 PNG. Once OIDC is configured, sign in with a verified test account, save a choice, then fetch the public email-linked URL after its cache lifetime and reset the choice.

   ~~~sh
   curl -fsS -G --data-urlencode "seed=deployment-check-$(date +%s)" \
     --data 'size=145' https://avatars.orbitrary.app/avatar.png | file -
   ~~~

Generated PNGs are disposable entries in `avatar.png_cache` with a 24-hour server-side lifetime. Set `AVATAR_CACHE_DIR` to a writable filesystem path if you want to put the cache on its own volume or give it a storage budget. Schedule `php bin/console cache:pool:prune` to remove expired files. Clear `avatar.png_cache` after replacing the rasterizer if pixel output changes.

A single PHP-FPM pool can serve the site and the image API. Set the pool's worker limit to fit the host and use the web server or hosting platform to limit requests to `/avatar.png`. If you enable accounts, back up the SQLite preferences database and keep the deployment secret available for restores. Omit query strings from routine access logs, especially for the sign-in callback.

## Run the checks

~~~sh
composer check
php bin/console lint:container --resolve-env-vars
php bin/console lint:twig templates
php bin/console lint:yaml config translations .github/workflows
node --check public/assets/avatars.js
~~~

`composer check` runs the standalone renderer check, PHPUnit, PHPStan at level 8 and PHP_CodeSniffer with PSR-12. The PNG tests use resvg. OIDC tests use synthetic claims and a mocked provider. The [GitHub Checks workflow](../.github/workflows/checks.yml) runs the checks and audits the locked dependency tree on pushes and pull requests using PHP 8.2, 8.5 and 8.6. It can also be started manually once the workflow is on the default branch.
