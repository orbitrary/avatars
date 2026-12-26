# Changelog

## [Unreleased]

### v0.2.2

#### Changed

- Offer each of Orbit's six spacesuits in its original finish and in graphite. All 12 variants support the same eight helmet options and two independent colors.

#### Fixed

- Keep the crew member and helmet interior visible behind all six mirrored visors in Orbit. Reflections now follow the curve of the glass and fade near the eyes in SVG, PNG and JPEG.

### v0.2.1

#### Added

- Ship Pilot, Sprout and Rover with six characters, 30 faces, 30 backgrounds and 20 props each. Administrators can download these ZIPs and publish editable copies under their own names. All supplied styles are read-only.
- Add Orbit with 20 crew members, 30 scenes and six spacesuits. Choose a clear helmet, one of six reflections or no helmet. Combine 12 optional objects with four suit extras, two directions and two independent colors.
- Support [hybrid style packs](docs/Orbit.md) with SVG artwork, transparent PNGs and two color masks per suit. Validate matching layers and helmet guides on import. Embed the PNGs in SVG downloads so profile links keep working across styles. The generator and editor explain the bitmap layers.
- Allow exported Orbit SVGs as profile pictures within the existing upload limits.
- Add eight poses to Pilot, Sprout and Rover. Style authors can mark SVG groups with `data-pose="head"` or `data-pose="face"` to keep features and accessories aligned. The editor offers separate dice buttons for the two colors in vector and hybrid packs.
- Let administrators choose the default style and hide individual styles with or without keeping direct links active.
- Let account owners choose a style and individual features, including Comet's head angle. Preview changes and copy the saved profile link in the editor.

#### Changed

- Make `/avatar.svg`, `/avatar.png` and `/avatar.jpg` follow the profile or the configured default. Use these links in the generator and the first Authentik template. Named style URLs still select a specific generator.
- Expand Comet to 30 faces, 30 background patterns and 20 accessories, including 12 objects held in the cat's paws. Catalogue v3 reassigns automatic portraits once at the existing URLs.
- Allow style ZIPs up to 10 MiB and 12 MiB of expanded artwork. Set project upload limits for Symfony CLI and report lower PHP limits in administration. Personal images retain the 1 MiB limit.
- Use softer colors for the 30 Rover scenes to keep the character distinct at small sizes.

### v0.2.0

#### Added

- Style-specific SVG, PNG and JPEG URLs with direct email seeds, public aliases and fresh random portraits for empty seeds.
- Copyable Authentik URL templates for each style. The image API accepts Authentik's MD5 email digest and existing SHA-256 digests via `email_hash`.
- A protected Comet catalogue, a downloadable starter character and administration for validated SVG layers and ZIP archives.
- Local accounts, verified OIDC linking, password and email changes, language preferences and localized confirmation messages with optional HTML overrides. Administrators can disable local registration independently of sign-in.
- A seed editor with live previews and support for uploading or removing a personal avatar.
- First-run administrator setup, automatic secret generation and an administration page with environment overrides.
- Analemma wordmarks, an adaptive favicon and light and dark README banners. The generator, sign-in and registration pages share a lake panorama that adapts to desktop and mobile screens.

#### Changed

- Show the image URL in a read-only field with an inline copy button below the avatar. Copy and download actions use the latest seed while the preview loads. Expand **Show HTML** under **How it works** to copy the image tag.
- Rename the project, Composer package, CLI, application namespace and release feed identifier to Analemma. Use `ANALEMMA_*` settings and `var/storage/analemma.sqlite`. The public image endpoints still use `avatar.svg`, `avatar.png` and `avatar.jpg`.
- Detect the current address for image links and allow a fixed public base URL for other hosts and subdirectories. Require that address for confirmation mail.
- Default to 512 × 512 pixels and accept sizes from 1 to 1024 pixels. Revalidate stable URLs against current artwork and skip caches for random requests.
- Store account data, uploads and published styles in SQLite. Keep generated images in the expiring cache. The new accounts start without the anonymous preferences from the previous preview.
- Require DOM, GD, mbstring, ZIP and Symfony Mailer for the web service.

### v0.1.1

#### Added

- English and German website translations with a language switcher and automatic discovery of YAML catalogues.
- Automatic and manual release checks with a configurable update channel and feed URL.
- Installed version in the website footer.

### v0.1.0

#### Added

- Initial deterministic SVG avatar generator written in PHP.
- Reproducible Comet portraits generated from arbitrary input strings.
- Configurable visual combinations based on predefined mascot artwork.
- Standalone PHP interface and command-line generator.
- Collection of 250 example avatars.
- Local rendering without external services or runtime dependencies.
- Usage examples and integration documentation.
- Symfony playground and embeddable PNG endpoint with temporary caching.
- Optional OpenID Connect sign-in for editing email-linked portraits.
- OIDC signing support for RSA and EC P-256/P-384 certificates and configurable email verification.
- Shared catalogue with 21 faces, 22 palettes, 12 patterns, 12 symbols and 8 scarves.
- Random seed selection in the playground and a configurable filesystem cache location.
- PHPUnit, PHPStan and PHP_CodeSniffer checks.

#### Changed

- Separated avatar generation from the Comet theme into an independent project.
- Moved the standalone SVG renderer and the web service to one catalogue.

### v0.0.0

#### Added

- Initial preview

## Releases
