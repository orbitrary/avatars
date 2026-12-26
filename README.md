<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/header-dark.svg">
  <img src="docs/images/header-light.svg" alt="Analemma. Avatar generator." width="1200">
</picture>

# Analemma

Analemma is a self-hosted avatar generator. Turn an email address or any other text into a square SVG, PNG or JPEG without signing in.

<p>
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/images/styles-dark.webp">
    <img src="docs/images/styles-light.webp" width="1200" alt="Twenty avatars in five columns showing Comet the ninja cat, Pilot portraits, Sprout plants and fungi, Rover robots and the Orbit space crew.">
  </picture>
</p>

The first three rows compare the seeds `mint`, `mira` and `delta` across all five styles. The **Custom** row pairs `mint` with [choices from the editor](docs/Web-service.md#accounts-and-pictures), including Comet’s graphite helmet and red scarf in Orbit.

<details>
<summary>Recreate the five custom avatars</summary>

Sign in, open `/account` and enter `mint` as the **Custom seed**. Pick a style and set its options in the order shown in the English editor.

| Style | Selections |
| --- | --- |
| Comet | Starry, Midnight, Sparkles, Automatic, Crystal, Right |
| Pilot | Curls, Freckles, Glasses, Reef, Lean left, Orange, Blue |
| Sprout | Mushroom, Reading glasses, Teapot, Jungle, Tilt right, Plum, Mint |
| Rover | Axolotl, Wink, Rubber duck, Snowfield, Tilt left, Pink, Iris |
| Orbit | Comet, Viper · Graphite, Clear visor, No object, Comet’s scarf, Mountain night, Look left, Indigo, Coral |

</details>

## Embed an avatar

Try `/rover/avatar.png?seed=mira` on your Analemma instance for the robot dog holding a daisy. Change `rover` to `sprout` for the sunflower.

For a profile link, use `/avatar.png` with an email address or public alias. The image follows the site default until the owner picks a style or uploads a picture. On the same host as Analemma, use a relative URL.

~~~html
<img src="/avatar.png?seed=nova%40example.org&amp;size=512"
     width="256" height="256" alt="Profile avatar">
~~~

For another site, copy the **Image URL** below the preview or select **Show HTML** under **How it works**.

- **Reuse a seed** for repeatable results. The seed is visible in the URL. Choose **Random seed** or set a public alias to keep your email address out of shared links.
- **Get a fresh avatar** on every request by leaving `seed` empty or omitting both `seed` and `email_hash`.
- **Set the edge length** with `size` in pixels, from 1 to 1024. The default is 512.
- **Choose a format** with `.svg`, `.png` or `.jpg`. Orbit SVGs embed PNG layers, so enlarging them can reveal pixels.

A personal upload takes priority with or without a style in the URL. For a PNG or JPEG upload, use the matching extension. See the [image API](docs/Web-service.md#image-api) for email hashes, caching and error responses.

## Run the website

Install PHP 8.2 or newer with DOM, GD (PNG and JPEG), mbstring, OpenSSL, PDO SQLite and ZIP. Install Composer, Symfony CLI and [resvg](https://github.com/linebender/resvg/releases) on your `PATH`.

~~~sh
composer install
symfony serve
~~~

Open the address printed by Symfony CLI. The website supports English and German. To [add a language](docs/Web-service.md#add-a-language), translate a YAML catalogue.

1. [Set up the first administrator](docs/Web-service.md#first-administrator) at `/login` with your email address and `APP_SECRET`. If you leave `APP_SECRET` unset, Analemma generates it in `var/storage/settings.json` on first use. Choose a separate password to finish setup.
2. Open `/admin` to configure OAuth, the default style and the [public address](docs/Web-service.md#public-address). Image links use the current address unless you set `ANALEMMA_PUBLIC_URL`.
3. Local registration is enabled by default. Before going public, set `ANALEMMA_PUBLIC_URL` and configure [confirmation mail](docs/Web-service.md#confirmation-mail), or disable registration with `ANALEMMA_REGISTRATION=0`.

Analemma caches generated images for up to 24 hours and stores custom styles and personal uploads in SQLite. The [web service guide](docs/Web-service.md) covers deployment, configuration, updates and checks. See [open decisions](docs/Open-decisions.md) for staging work.

## Customize an avatar

Sign in to choose a style and individual features. Leave any field on **Automatic** to let the seed decide. Comet uses coordinated palettes. The other four styles let you choose two colors independently.

- [Comet](docs/Generator.md#customize-comet-in-php) has 30 expressions, 30 backgrounds, 20 accessories, 22 palettes and 12 sky symbols. Browse the [original Comet samples](examples/).
- [Pilot](docs/Styles.md#customize-pilot) combines six characters with hats, glasses and headphones that follow the head pose.
- [Sprout](docs/Styles.md#customize-sprout) pairs six plants and fungi with containers ranging from teapots to rockets.
- [Rover](docs/Styles.md#customize-rover) gives six robotic animals different expressions and objects to carry.
- [Orbit](docs/Orbit.md) combines 20 crew members and 30 scenes with six suits in light and graphite finishes. Choose from eight helmet options, 12 objects, four suit extras and two directions.

Pilot, Sprout and Rover each have eight poses, 30 expressions, 30 backgrounds and 20 accessories.

Administrators can [choose the default and control visibility](docs/Web-service.md#default-style-and-visibility) for all five built-in styles. The originals are read-only. Download Pilot, Sprout, Rover or Orbit as a ZIP and [publish an edited copy](docs/Styles.md#publish-a-copy) under a new name.

## Render Comet from the command line

The standalone Comet renderer requires only PHP 8 and produces 768 × 768 SVGs. Run this command from the repository root.

~~~sh
php bin/analemma person-0042 > profile.svg
~~~

Open `profile.svg` in a browser. Change the ID to try another portrait. The [generator guide](docs/Generator.md) covers standard input, sample batches and verification. For a layered style, install the web dependencies and try the [Orbit example](docs/Orbit.md#render-in-php).

## Use it in PHP

From a script at the repository root, load the renderer and pass it a stable string.

~~~php
<?php
require_once __DIR__ . '/src/Avatar.php';

$svg = \Orbitrary\Comet\Avatar::svg('person-0042');
file_put_contents(__DIR__ . '/profile.svg', $svg);
~~~

To include the renderer in another project, keep [src/Avatar.php](src/Avatar.php), [src/AvatarCatalog.php](src/AvatarCatalog.php) and the complete [assets/avatar/](assets/avatar/) directory in the same relative locations.

Use an internal account ID that stays the same when someone changes their display name. Different IDs can produce the same portrait.

## Support and license

Use [GitHub issues](https://github.com/orbitrary/analemma/issues) for questions and suggestions. Follow the [security policy](SECURITY.md) for private reports. The project and its [illustrations and logos](assets/identity/README.md) use the [MIT license](LICENSE).
