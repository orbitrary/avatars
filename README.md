<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/header-dark.svg">
  <img src="docs/images/header-light.svg" alt="Avatars. Same ID, same cat." width="1200">
</picture>

# Avatars

Generate a Comet portrait from a stable ID. The Symfony web service includes a preview, a direct PNG URL and optional sign-in for editing the portrait linked to your email address. The standalone PHP and CLI renderer produces a 768 × 768 SVG without installing dependencies.

<p>
  <img src="examples/comet-0016.svg" width="104" alt="Comet on peach">
  <img src="examples/comet-0003.svg" width="104" alt="Comet on periwinkle">
  <img src="examples/comet-0007.svg" width="104" alt="Comet on yellow">
  <img src="examples/comet-0010.svg" width="104" alt="Comet on mint">
  <img src="examples/comet-0012.svg" width="104" alt="Comet on pink">
  <img src="examples/comet-0011.svg" width="104" alt="Comet on sky blue">
</p>

[Browse the original sample gallery](examples/) · [Generator guide](docs/Avatars.md)

## Run the website

Use PHP 8.2 or newer with PDO SQLite and OpenSSL, Composer, and [resvg](https://github.com/linebender/resvg/releases) on your `PATH`. Then run:

~~~sh
composer install
symfony serve
~~~

Open the address printed by Symfony CLI. The website supports English and German. Use the language menu to switch languages or [add a YAML translation](docs/Web-service.md#add-a-language).

Enter a seed or use **Random seed** to try a portrait. The image URL takes a URL-encoded seed and an optional size:

~~~html
<img src="https://avatars.orbitrary.app/avatar.png?seed=person-0042&amp;size=128" alt="Profile avatar" width="128" height="128">
~~~

See the [web service guide](docs/Web-service.md) for all parameters, SSO setup, deployment and checks. [Open decisions](docs/Open-decisions.md) records items for the first production rollout.

The footer shows the installed version. Click it to [check for updates](docs/Web-service.md#check-for-updates) on the configured channel.

## Create an avatar

Use PHP 8 with the command-line interface. Run the following in the directory containing this README.

~~~sh
php tools/avatars/avatar.php person-0042 > profile.svg
~~~

Open `profile.svg` in a browser. Change the ID to try another portrait. The CLI uses the same catalogue as the PNG endpoint.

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

The [generator guide](docs/Avatars.md) covers standard input, sample batches, file layout and verification.

## Support and license

Use [GitHub issues](https://github.com/orbitrary/avatars/issues) for questions and suggestions. Follow the [security policy](SECURITY.md) for private reports. The project uses the [MIT license](LICENSE).
