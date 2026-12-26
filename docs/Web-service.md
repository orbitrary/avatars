# Analemma web service

Use the generator anonymously, sign in to edit your portrait or [publish a new style](Styles.md) as the administrator. The standalone [PHP and CLI renderer](Generator.md) works independently of the web service.

## Image API

On the home page, **Image API** takes you to the avatar preview. Select the copy icon at the end of the **Image URL** field to copy the full link. **Download** saves the image shown in the preview. For a complete image tag, expand **Show HTML** under **How it works**. Without JavaScript, submit the form and copy the URL or HTML manually.

Choose **Automatic** to generate a link such as `/avatar.png?seed=nova%40example.org`. It works before the owner creates an account. The same link follows later changes to their portrait.

| Request | Selection |
| --- | --- |
| `GET /avatar.{format}?seed={seed}&size={size}` | Use the owner's uploaded image first, then their saved style and features, then the [site default](#default-style-and-visibility). |
| `GET /{style}/avatar.{format}?seed={seed}&size={size}` | Use the named generator. An uploaded image still takes priority. Saved features apply only when the selected style matches the URL. |

Both routes accept `HEAD`. Try `/comet/avatar.png?seed=nova`, `/pilot/avatar.png?seed=nova`, `/sprout/avatar.png?seed=nova`, `/rover/avatar.png?seed=nova` and `/orbit/avatar.png?seed=nova` to compare the supplied styles.

| Input | Meaning |
| --- | --- |
| `style` | Optional path segment. Use the name of a published style to select its generator. |
| `format` | `svg` returns `image/svg+xml`, `png` returns `image/png` and `jpg` returns `image/jpeg`. |
| `seed` | A URL-encoded email address, public alias or other UTF-8 string up to 4096 bytes without ASCII control characters. An empty seed or a request without either identifier makes a fresh random draw each time. |
| `email_hash` | An alternative to `seed` for email lookup. Use 32 lowercase hexadecimal digits for MD5 or 64 for SHA-256. Sending both identifiers returns `400`, even with `seed=`. |
| `size` | Square side length from 1 to 1024 pixels. Use one to four decimal digits without a unit. Defaults to 512. |

Every generator supports all three formats. [Orbit](Orbit.md) and its copies embed static PNG layers in the SVG. The file is self-contained, including when a profile switches to Orbit at an existing `/avatar.svg` URL. Increasing the SVG display size cannot add detail to the embedded PNGs. For a client that strips embedded images, choose `.png` or `.jpg`.

For a 256-pixel profile picture on a high-density screen, use the default 512-pixel output and display it at half size. Replace `https://portraits.example.org` in the examples with the [public address](#public-address) of your installation.

~~~html
<img src="https://portraits.example.org/avatar.png?seed=nova%40example.org" width="256" height="256" alt="Profile avatar">
~~~

An external service can insert the email address into `seed` directly. URL-encode the value, including any `+` as `%2B`. For example, `nova+work@example.org` becomes `nova%2Bwork%40example.org`. Email addresses are trimmed and lowercased.

For [Authentik](#authentik-avatar-url), pass its MD5 value as `email_hash`. This matches the email seed even before registration. SHA-256 also resolves saved accounts. For an unknown address, a SHA-256 request keeps its own deterministic fallback. A hash passed to `seed` is ordinary text.

An address or alias resolves to its owner's uploaded picture or saved generator settings. Other strings are case-sensitive and retain surrounding spaces. A saved custom seed is used as input directly, without following further aliases. Different seeds can select the same drawing. When you leave the field empty, the embedded URL stays random. The download button keeps the exact draw from the preview. Use **Random seed** on the home page to get a new, repeatable URL instead.

**Privacy.** Anyone with a link can view the portrait. A raw email address appears in its URL. An email digest is guessable if the address is known. Use a public alias to leave the email address out of shared links. Omit query strings from routine access logs, especially on image, confirmation and callback routes.

### Responses and cache

- Images allow cross-origin embedding and anonymous CORS. `HEAD` returns headers without rasterization. A fixed request includes a weak `ETag`. Clients must revalidate before reuse. `If-None-Match` can return `304` while the underlying image is unchanged.
- Random requests skip both the server cache and HTTP storage. For fixed inputs, the server caches each combination of source artwork, output format and size for 24 hours. Changing the artwork gives it a new cache key.
- Invalid input returns `400`, an unknown or disabled style or an unknown extension returns `404` and a rasterizer failure returns `503` with `Retry-After: 30`. A mismatched personal image format is a successful blank image, as described below.

## Run locally

Install PHP 8.2 or newer with DOM, GD with PNG and JPEG support, mbstring, OpenSSL, PDO SQLite and ZIP. Install Composer, Symfony CLI and the [resvg executable](https://github.com/linebender/resvg/releases). Use resvg 0.51.0 to match CI. Put it on the PHP worker's `PATH` or set `ANALEMMA_RESVG_BINARY` to its absolute path.

~~~sh
composer install
symfony serve --no-tls --port=8000
~~~

Open the address printed by Symfony CLI. The project [php.ini](../php.ini) sets the upload limits for this local server. Copied image links automatically use that address. Try an arbitrary seed, an email and a fresh random JPEG.

~~~sh
curl -fsSG --data-urlencode 'seed=Moon base / 42' --data 'size=128' \
  http://127.0.0.1:8000/comet/avatar.svg -o /tmp/avatar.svg
curl -fsSG --data-urlencode 'seed=nova+test@example.org' \
  http://127.0.0.1:8000/avatar.png -o /tmp/avatar.png
curl -fsS 'http://127.0.0.1:8000/rover/avatar.jpg?size=96' -o /tmp/avatar.jpg
curl -fsS 'http://127.0.0.1:8000/orbit/avatar.svg?seed=starlight-8' -o /tmp/orbit.svg
~~~

## First administrator

1. Open `/login`. If `APP_SECRET` is missing, Analemma generates 32 random bytes, writes them as hexadecimal in `var/storage/settings.json` and reuses the value across requests. Read the value on the host as the application owner. Keep this file private.
2. Sign in with your email address and `APP_SECRET` as the initial password. Choose the address your SSO provider verifies. Finish setup within ten minutes by choosing a different password. Only one administrator can be created. The secret stops working as a login once setup is complete.
3. Open `/admin` to manage [styles](Styles.md) and settings. Configure OIDC, sign out and sign back in through the provider with the same verified email address to link the administrator. Retain the local password for provider outages.

Complete setup before opening the site to users. Serve it over HTTPS. Keep the application secret and server-side configuration out of Git and screenshots.

## Configuration

Set options in `/admin` or provide them through the environment or `.env.local`. An explicitly supplied value takes priority, disables the field in the UI and is ignored on form submissions. Remove that override to use the saved value or the [application default](../src/Configuration/Settings.php). `APP_ENV` and `APP_DEBUG` are set by [the project environment](../.env) before Symfony boots. Leave a private field blank to keep it. Use its clear checkbox to remove an optional credential.

| Variable | Default and use |
| --- | --- |
| `APP_ENV`, `APP_DEBUG` | Ship as `dev` and `0`. Use `prod` and `0` in production. |
| `APP_SECRET` | Automatically generated unless supplied. Keep the same value between releases. |
| `ANALEMMA_PUBLIC_URL` | Empty. Detect the current address for image links. Set an explicit [public address](#public-address) for mail. |
| `ANALEMMA_DEFAULT_STYLE` | `comet`. Name of a visible supplied or custom style for automatic links. |
| `ANALEMMA_STYLE_VISIBILITY` | Empty. All styles are visible. See [default style and visibility](#default-style-and-visibility) for overrides. |
| `ANALEMMA_REGISTRATION` | `1`. Set to `0` to disable local registration and pending signup confirmations. Existing local credentials, first setup and OIDC sign-in remain available. |
| `MAILER_DSN`, `MAILER_FROM` | Empty by default. See [confirmation mail](#confirmation-mail). |
| `OIDC_ISSUER`, `OIDC_CLIENT_ID`, `OIDC_CLIENT_SECRET`, `OIDC_REDIRECT_URI` | Supply all four to enable [SSO](#openid-connect). |
| `OIDC_REQUIRE_VERIFIED_EMAIL` | `1`. Controls acceptance of provider assertions without proof of ownership. |
| `ANALEMMA_UPDATE_CHANNEL`, `ANALEMMA_UPDATE_URL` | `dev` and `https://docs.aavion.dev/versions.json`. See [update checks](#check-for-updates). |
| `ANALEMMA_RESVG_BINARY` | `resvg` on the process path, or an absolute path to the executable. |
| `ANALEMMA_CACHE_DIR` | Symfony's application cache directory. An override must point to a writable private directory. |
| `ANALEMMA_DB_PATH` | `var/storage/analemma.sqlite`. Use a persistent absolute path outside `public/`. |

Changing the database path in the admin form creates a snapshot in a new `.sqlite` file and leaves the original intact. Pause other writes during this change. A path supplied in the environment directly selects that database, so copy it first when moving an existing installation. Use the same settings for PHP-FPM and console jobs.

### Default style and visibility

Open **Administration → Avatar styles**. Choose a visible default, set each style's availability and save the changes together. Changes take effect on the next request, including requests with a previous `ETag`. An account with its own design keeps that design when the site default changes.

| Setting | New selections | Named image URL | Profile using this style |
| --- | --- | --- | --- |
| Visible | Available | Works | Keeps its design |
| Hidden | Omitted | Works for anyone who knows the URL | Keeps its design and can still edit it |
| Disabled | Omitted | Returns `404` | Uses the default until reactivation or a new selection |

Administrators can still preview all styles and [export the style packs](Styles.md#publish-a-copy). The same settings can be supplied in `.env.local`.

~~~dotenv
ANALEMMA_DEFAULT_STYLE=sprout
ANALEMMA_STYLE_VISIBILITY=pilot:hidden,rover:disabled
~~~

Separate entries with commas. Omitted styles remain visible. If an environment override names an unavailable default, Analemma uses the first visible style, starting with Comet. The form requires a visible default. If an environment override hides or disables every style, Analemma restores Comet so automatic links keep working.

### Public address

Leave `ANALEMMA_PUBLIC_URL` empty to use the current request's scheme, host, port and installation path for embedded images, account links and Authentik templates. Behind a reverse proxy, forward the external address correctly or set a fixed public URL. Use `/admin` or `.env.local` to set the full address, including any public directory.

~~~dotenv
ANALEMMA_PUBLIC_URL=https://portraits.example.org/people
~~~

With this setting, the Comet PNG URL starts with `https://portraits.example.org/people/comet/avatar.png`. The configured directory replaces the local mount path. Previews and downloads still load from the current site. Clear the setting to return to automatic links.

Use HTTPS in production. For local mail tests on port 8000, use `http://127.0.0.1:8000`. Omit credentials, query strings and fragments. [OIDC callbacks](#openid-connect) have their own explicit redirect URI.

## Accounts and pictures

- Use `/register` to select a language and local password. Passwords must contain at least 10 characters and at most 72 bytes. Use `/profile` to change a password, email address or language, or to follow the browser language. An SSO-linked address can only be changed at the provider. A signed-in SSO user can add a local password.
- In `/account` type a custom seed and leave the input to preview it, or roll the dice. An empty field restores the email-derived seed. A custom seed applies across styles. Changes stay private until you save.
- Choose a style and any individual details. Pilot, Sprout and Rover each offer a character, expression, prop, background, pose and two independent colors. [Orbit](Orbit.md) offers a crew member, suit, helmet, object, suit extra, scene, direction and two colors. The mirrored visors keep the face visible. The die beside a color changes only that color. [Custom sets](Styles.md#plan-the-editor-controls) expose the options their files support. Without JavaScript, use **Update preview and options** after changing styles.
- A saved style or any explicit feature keeps that style when the default changes. Leave the style at **Use default** and all features on **Automatic** to follow the site default. **Reset to generated avatar** clears the custom seed, style and features while keeping the alias. The profile link below the preview always points to the saved portrait.
- A public alias replaces the email in the share URL. The email continues to work. Aliases are unique, trimmed, lowercased, at most 128 UTF-8 bytes and exclude `@` and ASCII control characters. Clear the field and save to release the alias.
- Upload an SVG, PNG or JPEG up to 1 MiB and 1024 × 1024 pixels. Rectangular uploads are center-cropped. Use the [static SVG subset](Styles.md#export-static-svg) with literal colors. You can upload exported Orbit SVGs within the same limits. An uploaded picture overrides generation across published styles. SVG uploads support all output formats. PNG uploads require `.png` and JPEG uploads require `.jpg`. Other extensions return a blank SVG, transparent PNG or white JPEG at the requested size. Delete the upload to restore the saved generator settings.
- A change to credentials or a new identity link invalidates old sessions. Sessions expire after one hour. Signing out ends the local session.

## Confirmation mail

An empty `MAILER_DSN` permits local registration and email changes without proof of mailbox ownership. Enable delivery before opening registration to untrusted users. When the transport is configured, the new account or address takes effect only after confirmation. A delivery failure leaves the existing state intact. The old email address continues working until the change is confirmed.

Set `ANALEMMA_PUBLIC_URL` before enabling delivery. Confirmation links carry account tokens and use only this configured address. A missing or invalid address with an active mail transport blocks delivery and leaves the account unchanged.

Use an SMTP or SMTPS DSN, for example `smtp://127.0.0.1:1025` for a local mail catcher. Set `MAILER_FROM` to a valid sender address. Otherwise Analemma uses `noreply@` followed by the public hostname. Symfony Mailer sends the message with localized HTML and plain text. A link expires after one hour. Opening it does not change account data. Submit the form to confirm and supply the chosen password for registrations. A successful resend replaces the earlier link for that operation.

To customize the HTML, copy [mail-template.html.sample](../mail-template.html.sample) to `mail-template.html` at the project root. For a localized version, use `mail-template.de.html` or another installed locale. Both overrides are ignored by Git. The lookup order is the exact locale, then the unsuffixed file, then the built-in HTML with the translated message catalogue. The application never reads the sample at runtime.

The placeholders `{{language}}`, `{{subject}}`, `{{message}}`, `{{email}}`, `{{url}}`, `{{action}}`, `{{expiry}}` and `{{ignore}}` are replaced with HTML-escaped values. Keep `{{url}}` in a link. The message describes registration, an address change or a provider link as appropriate. Templates are plain HTML with substitutions and cannot execute PHP or Twig.

## Check for updates

The generator shows the numeric version from `composer.json` in the footer. The first visit checks for newer releases. Click the version to check again. The result appears above the footer. Expand the release notes or follow the optional HTTPS download link to review a release. Installation is manual.

Use the admin form, the environment or `.env.local` to change the defaults.

~~~dotenv
ANALEMMA_UPDATE_CHANNEL=dev
ANALEMMA_UPDATE_URL=https://docs.aavion.dev/versions.json
~~~

For example, version 0.2.2 on the dev channel appends `?check=Analemma__v0.2.2-dev` to the URL. The query contains only the project name, installed version and channel. The image endpoints and standalone generator work independently of the feed.

- Set `ANALEMMA_UPDATE_CHANNEL=stable` or leave the value empty to query the stable release (for example, `Analemma__v0.2.2`). The channel is independent of `APP_ENV`.
- Set `ANALEMMA_UPDATE_URL` to the new HTTPS endpoint without the `check` parameter when it is ready. An empty value disables checks. Use the same schema 1 format as Asterism. The feed must identify the project as `Analemma`.
- Automatic checks share a result for eight hours. Manual checks share a result for 30 seconds. On failure, the site keeps the last known release and retries automatically on the next visit after five minutes. An unknown project is a failed check.

Keep `composer.json` in the deployment. Set its numeric `version` for each release, refresh the lock file with `composer update --lock --no-install --no-scripts` and run `composer validate --strict --no-check-version`.

## Add a language

The website uses the browser's preferred supported language and falls back to English. Choosing a language in the header or visiting `/?lang=de` saves the choice in the `ANALEMMA_LANG` cookie for one year. The generator keeps the seed, size, format and style when you switch languages. While signed in, the switcher overrides your profile language for the current session. Saving a language in `/profile` applies it immediately and clears the session override. Public image URLs and cache keys are language independent.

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

## OpenID Connect

Register a confidential OpenID Connect web client with your identity provider. The provider needs discovery, Authorization Code flow with S256 PKCE, ID tokens signed with RS256, ES256 or ES384, and the `openid email` scopes. Analemma reads the address from the ID token or from the same subject's UserInfo response. Supported token endpoint authentication methods are `client_secret_basic` and `client_secret_post`.

Register the exact public URL of `/login/callback`, including the installation path. For example, a root installation could use `https://portraits.example.org/login/callback`. For local SSO tests register a separate development client with `http://127.0.0.1:8000/login/callback` if your provider allows loopback HTTP. Set these values in the admin form or environment.

| Variable | Value |
| --- | --- |
| `OIDC_ISSUER` | Exact HTTPS issuer from the provider. |
| `OIDC_CLIENT_ID` | Registered client ID. |
| `OIDC_CLIENT_SECRET` | Confidential client secret. |
| `OIDC_REDIRECT_URI` | Registered callback. |
| `OIDC_REQUIRE_VERIFIED_EMAIL` | Defaults to `1`. Only use `0` when the provider controls the address assignments. |

A verified email assertion from the provider needs no second email. A returning identity is identified by issuer and subject. A verified address can link a new provider identity to a local account with the same address. An unverified local registration loses its old password and sessions on that link. The administrator retains the personal password set during setup and always needs a verified provider address for SSO.

With mail configured, an unverified provider address requires a confirmation link before the first sign-in or address change. Confirm the link and return to the same SSO provider. Without mail, the default is to reject unverified assertions. Setting `OIDC_REQUIRE_VERIFIED_EMAIL=0` allows an unverified identity to create a separate account when no mailer is available. It cannot claim an existing local account by email alone.

An authenticated SSO user can set a password directly in the profile. A signed-out visitor registering the address of a verified SSO-only account must instead confirm mailbox access and provide the new password. Without mail, use the signed-in profile for that operation.

### Authentik avatar URL

Copy the first URL from **Administration → Avatar URLs for Authentik** to [Authentik's Avatars setting](https://docs.goauthentik.io/sys-mgmt/settings/#avatars). It follows the user's profile and works independently of OIDC. To request a particular generator, choose its named URL instead.

~~~text
https://portraits.example.org/avatar.png?email_hash=%(mail_hash)s
~~~

Authentik's [custom URL formatter](https://github.com/goauthentik/authentik/blob/main/authentik/lib/avatars.py) inserts the MD5 digest of the lowercase email address. Analemma uses it for public image lookup only. Authentication and account linking require separate credentials. Use the same extension as a personal bitmap upload, or an SVG upload for all formats. Authentik probes the URL with `HEAD`, so make sure the service is reachable from its server.

### Authentik

Create a confidential [OAuth2/OIDC provider](https://docs.goauthentik.io/add-secure-apps/providers/oauth2/) and link it to an application such as `analemma`. Use the generated client ID and secret, enable the authorization code grant, and register the full `OIDC_REDIRECT_URI` as a strict redirect URI.

- Use the per-application issuer mode. Copy the discovery document's `issuer` into `OIDC_ISSUER` exactly, including its trailing slash. For example, use `https://sso.example.invalid/application/o/analemma/` for the `analemma` app on that host. Its discovery URL ends in `/application/o/analemma/.well-known/openid-configuration`.
- Select a signing key and leave the encryption key unset. Authentik uses RS256 for RSA keys, ES256 for EC P-256 and ES384 for EC P-384. To reuse a TLS certificate, select its [certificate and private key pair](https://docs.goauthentik.io/sys-mgmt/certificates/#import-certificate-with-private-key) in Authentik. Analemma retrieves the public signing key from JWKS. Authentik supports S256 PKCE and advertises both supported client authentication methods. Analemma selects HTTP Basic when available.
- Assign the `openid` and `email` scopes. Starting with Authentik 2025.10, the default `email` mapping returns `email_verified: false`. Use Authentik's [verified-email mapping guide](https://docs.goauthentik.io/add-secure-apps/providers/oauth2/verify-email-address/) to replace it with a mapping that reflects verification of the user's current address. Analemma accepts the verified claims from the ID token or UserInfo, so Authentik's **Include claims in ID token** setting can be on or off.

For an existing account, the guide also describes adding a mandatory **Account Confirmation** email stage to a login flow after password and MFA validation. The flow sends the link to the address already on the account and records the confirmed address for the mapping.

## Deploy Analemma

Analemma loads the read-only styles `comet`, `pilot`, `sprout`, `rover` and `orbit` directly from `assets/`. SQLite stores custom styles and personal uploads.

1. Install the [runtime requirements](#run-locally) and allow PHP to launch resvg through `proc_open`. Set `APP_ENV=prod` and `APP_DEBUG=0`. Keep `composer.json`, `config/`, `assets/`, `templates/` and `translations/` in the deployment.
2. Serve static files from `public/` only. Route other requests, including image URLs, to `public/index.php`. Preserve query parameters and cache headers. Configure HTTPS and allow multipart uploads up to the 10 MiB style limit. Set `upload_max_filesize=10M` and `post_max_size=12M` in the serving PHP configuration and allow at least 12 MiB per request in the web server and reverse proxy. The administration page warns about lower PHP file limits.
3. Give the application owner write access to `var/` and the SQLite directory. Persist `var/storage/`, any custom database path and active mail templates across deployments. Back up these files together. Settings can contain SMTP and provider credentials. SQLite stores accounts, addresses, password hashes, selected options, uploaded pictures and styles.
4. Install locked dependencies and clear the Symfony cache under the deployment identity. This also refreshes the validated style packs after an update.

   ~~~sh
   composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
   php bin/console cache:clear
   php bin/console lint:container --resolve-env-vars
   ~~~

5. Complete [administrator setup](#first-administrator). Configure the public URL and email transport before testing a real account. Set `ANALEMMA_PUBLIC_URL` in the shell to your public address and confirm that the following request returns a 145 × 145 PNG.

   ~~~sh
   curl -fsSG --data-urlencode "seed=deployment-check-$(date +%s)" \
     --data 'size=145' "${ANALEMMA_PUBLIC_URL%/}/avatar.png" | file -
   ~~~

The `analemma.image_cache` pool stores all three formats for 24 hours. Schedule `php bin/console cache:pool:prune` to remove expired entries. Clear the pool after a rasterizer change. Set a filesystem budget and limit requests to the image routes at the web server if needed. No generated avatar files need to be backed up.

## Run the checks

~~~sh
composer validate --strict --no-check-version
composer audit --locked
APP_ENV=test php bin/console cache:clear
composer check
php bin/console lint:container --resolve-env-vars
php bin/console lint:twig templates
php bin/console lint:yaml config translations .github/workflows
node --check public/assets/analemma.js
~~~

`composer check` runs the standalone renderer check, PHPUnit, PHPStan at level 8 and PHP_CodeSniffer with PSR-12. Raster tests use resvg and GD. Account tests use in-memory SQLite and a test transport that sends no external mail. OIDC tests use synthetic claims and a mocked provider. The [GitHub Checks workflow](../.github/workflows/checks.yml) runs the checks and audits the locked dependency tree on pushes and pull requests using PHP 8.2, 8.5 and 8.6. It can also be started manually once the workflow is on the default branch.
