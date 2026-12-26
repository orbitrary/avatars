<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/header-dark.svg">
  <img src="docs/images/header-light.svg" alt="Analemma. Avatar generator." width="1200">
</picture>

# Analemma

Generate a square SVG, PNG or JPEG from an email address or any text. Use `/avatar.png?seed=nova%40example.org` for a profile link that follows the site default and later changes by the account owner. To keep the generator fixed, include the style name in the path. A [personal upload](docs/Web-service.md#accounts-and-pictures) takes priority on both routes.

| Style | Example URL | Artwork |
| --- | --- | --- |
| [Comet](docs/Generator.md#customize-comet-in-php) | `/comet/avatar.png?seed=nova` | A ninja cat with 30 expressions, 30 backgrounds, 20 accessories, 22 palettes and 12 sky symbols. |
| [Pilot](docs/Styles.md#customize-pilot) | `/pilot/avatar.png?seed=nova` | Six characters with eight head poses, 30 expressions, 30 backgrounds and 20 accessories. |
| [Sprout](docs/Styles.md#customize-sprout) | `/sprout/avatar.png?seed=nova` | Six garden characters with eight poses, 30 expressions, 30 backgrounds and 20 containers. |
| [Rover](docs/Styles.md#customize-rover) | `/rover/avatar.png?seed=nova` | Six robotic companions with eight poses, 30 expressions, 30 backgrounds and 20 finds. |
| [Orbit](docs/Orbit.md) | `/orbit/avatar.svg?seed=starlight-8` | 20 crew members, 30 scenes, 12 suit variants with eight helmet options each, 12 objects, four suit extras and two directions. |

All five supplied styles are read-only. Administrators can [choose the default and control visibility](docs/Web-service.md#default-style-and-visibility) for each style. Download Pilot, Sprout, Rover or Orbit as a ZIP and [publish an edited copy](docs/Styles.md#publish-a-copy) under a new name.

Sign in to [customize your avatar](docs/Web-service.md#accounts-and-pictures). Choose individual features and leave the rest on **Automatic**. Pilot, Sprout, Rover and Orbit each offer two independent colors. Comet uses coordinated palettes.

<p>
  <img src="examples/comet-0016.svg" width="104" alt="Comet on peach">
  <img src="examples/comet-0003.svg" width="104" alt="Comet on periwinkle">
  <img src="examples/comet-0007.svg" width="104" alt="Comet on yellow">
  <img src="examples/comet-0010.svg" width="104" alt="Comet on mint">
  <img src="examples/comet-0012.svg" width="104" alt="Comet on pink">
  <img src="examples/comet-0011.svg" width="104" alt="Comet on sky blue">
</p>

[Original Comet samples](examples/) · [Current Comet catalogue](docs/Generator.md#customize-comet-in-php) · [Orbit PHP example](docs/Orbit.md#render-in-php)

## Run the website

Install PHP 8.2 or newer with DOM, GD (PNG and JPEG), mbstring, OpenSSL, PDO SQLite and ZIP. Install Composer, Symfony CLI and [resvg](https://github.com/linebender/resvg/releases) on your `PATH`.

~~~sh
composer install
symfony serve
~~~

Open the address printed by Symfony CLI. Try the generator in English or German. You can [add a language](docs/Web-service.md#add-a-language) with a YAML catalogue. The public image endpoint needs no account. For an image on the same host at the site root, use a relative URL.

~~~html
<img src="/avatar.png?seed=nova%40example.org&amp;size=512" alt="Profile avatar" width="256" height="256">
~~~

For other sites, use the copy icon in the **Image URL** field below the avatar or expand **Show HTML** under **How it works** to copy the image tag. Analemma detects the current address. Set [`ANALEMMA_PUBLIC_URL`](docs/Web-service.md#public-address) in `/admin` or `.env.local` to use a fixed public address. This setting is required for confirmation emails.

The [image API](docs/Web-service.md#image-api) supports `.svg`, `.png` and `.jpg` for every generator. Orbit SVGs embed the transparent PNG layers and their color masks. They work offline and retain the original resolution of the bitmap details. Personal PNG and JPEG uploads require the matching URL extension.

Set `size` to a value from 1 to 1024 pixels. The default is 512. Use `?seed=` on its own or omit both `seed` and `email_hash` for a fresh draw on every request. Choose **Random seed** for a repeatable link or set a public alias in your account to keep your email address out of shared URLs. Analemma caches generated images for up to 24 hours and stores custom styles and personal uploads in SQLite.

For Authentik, copy the [avatar URL template](docs/Web-service.md#authentik-avatar-url) for the automatic link or a specific style.

For the [first administrator](docs/Web-service.md#first-administrator), open `/login` with your email address and `APP_SECRET`. The application generates it in `var/storage/settings.json` on first use if you do not supply one. Set a separate password to finish setup. Use `/admin` to configure Authentik and manage [custom styles](docs/Styles.md).

Local registration is enabled by default. Before opening the service to the public, configure [confirmation mail](docs/Web-service.md#confirmation-mail) or disable local registration with `ANALEMMA_REGISTRATION=0`.

The [web service guide](docs/Web-service.md) covers the API, accounts, configuration, updates, deployment and checks. See [open decisions](docs/Open-decisions.md) for staging work.

## Create an avatar

The standalone Comet renderer requires only PHP 8 and produces 768 × 768 SVGs. Run the following in the directory containing this README.

~~~sh
php bin/analemma person-0042 > profile.svg
~~~

Open `profile.svg` in a browser. Change the ID to try another portrait. To render a layered style after installing the web dependencies, try [the Orbit example](docs/Orbit.md#render-in-php).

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
