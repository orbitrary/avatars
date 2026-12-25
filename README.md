<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/header-dark.svg">
  <img src="docs/images/header-light.svg" alt="Analemma. Avatar generator." width="1200">
</picture>

# Analemma

Generate an avatar from an email address or any text. Embed a square SVG, PNG or JPEG with one URL, or sign in to change the portrait behind a link. The web service ships with Comet and supports [custom SVG styles](docs/Styles.md). The standalone PHP and CLI renderer produces 768 × 768 Comet SVGs without dependencies.

<p>
  <img src="examples/comet-0016.svg" width="104" alt="Comet on peach">
  <img src="examples/comet-0003.svg" width="104" alt="Comet on periwinkle">
  <img src="examples/comet-0007.svg" width="104" alt="Comet on yellow">
  <img src="examples/comet-0010.svg" width="104" alt="Comet on mint">
  <img src="examples/comet-0012.svg" width="104" alt="Comet on pink">
  <img src="examples/comet-0011.svg" width="104" alt="Comet on sky blue">
</p>

[Browse the original sample gallery](examples/) · [Generator guide](docs/Generator.md)

## Run the website

Install PHP 8.2 or newer with DOM, GD (PNG and JPEG), mbstring, OpenSSL, PDO SQLite and ZIP. Install Composer, Symfony CLI and [resvg](https://github.com/linebender/resvg/releases) on your `PATH`.

~~~sh
composer install
symfony serve
~~~

Open the address printed by Symfony CLI. Try the generator in English or German. You can [add a language](docs/Web-service.md#add-a-language) with a YAML catalogue. The public image endpoint needs no account. For an image on the same host at the site root, use a relative URL.

~~~html
<img src="/comet/avatar.png?seed=nova%40example.org&amp;size=512" alt="Profile avatar" width="256" height="256">
~~~

For other sites, use the copy icon in the **Image URL** field below the avatar or expand **Show HTML** under **How it works** to copy the image tag. Analemma detects the current address. Set [`ANALEMMA_PUBLIC_URL`](docs/Web-service.md#public-address) in `/admin` or `.env.local` to use a fixed public address. This setting is required for confirmation emails.

The [image API](docs/Web-service.md#image-api) supports `/comet/avatar.svg`, `/comet/avatar.png` and `/comet/avatar.jpg`. Set `size` to a value from 1 to 1024 pixels. The default is 512. An empty or omitted `seed` gives a fresh draw on each request. Choose **Random seed** for a repeatable link or set a public alias in your account to keep your email address out of shared URLs.

For Authentik, copy the [avatar URL template](docs/Web-service.md#authentik-avatar-url) for your style.

For the [first administrator](docs/Web-service.md#first-administrator), open `/login` with your email address and `APP_SECRET`. The application generates it in `var/storage/settings.json` on first use if you do not supply one. Set a separate password to finish setup. Use `/admin` to configure Authentik and download the editable [starter style](docs/Styles.md).

Local registration is enabled by default. Before opening the service to the public, configure [confirmation mail](docs/Web-service.md#confirmation-mail) or disable local registration with `ANALEMMA_REGISTRATION=0`.

The [web service guide](docs/Web-service.md) covers the API, accounts, configuration, updates, deployment and checks. See [open decisions](docs/Open-decisions.md) for staging work.

## Create an avatar

Use PHP 8 with the command-line interface. Run the following in the directory containing this README.

~~~sh
php bin/analemma person-0042 > profile.svg
~~~

Open `profile.svg` in a browser. Change the ID to try another portrait. The CLI uses the built-in Comet catalogue.

## Use it in PHP

From a script at the repository root, load the renderer and pass it a stable string.

~~~php
<?php
require_once __DIR__ . '/src/Avatar.php';

$svg = \Orbitrary\Comet\Avatar::svg('person-0042');
file_put_contents(__DIR__ . '/profile.svg', $svg);
~~~

To include the renderer in another project, keep [src/Avatar.php](src/Avatar.php), [src/AvatarCatalog.php](src/AvatarCatalog.php) and the complete [assets/avatar/](assets/avatar/) directory in the same relative locations. The PHP namespace is `Orbitrary\Comet`. The renderer works independently of any theme.

## Choose a stable ID

Use an internal account ID that stays the same when someone changes their display name. Different IDs can produce the same portrait. Use your account ID to identify a person and the SVG for display.

The [generator guide](docs/Generator.md) covers standard input, sample batches, file layout and verification.

## Support and license

Use [GitHub issues](https://github.com/orbitrary/analemma/issues) for questions and suggestions. Follow the [security policy](SECURITY.md) for private reports. The project and its [illustrations and logos](assets/identity/README.md) use the [MIT license](LICENSE).
