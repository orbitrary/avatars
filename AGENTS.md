# Working on Analemma

This repository contains the Analemma web service (`Orbitrary\Analemma`) and the standalone Comet renderer (`Orbitrary\Comet`). Read [the guide](docs/Generator.md) for the input rules and batch behaviour. Keep the public entry point `Orbitrary\Comet\Avatar::svg(string $seed)` usable without a framework, database or external service.

## Maintain the catalogue

- [src/AvatarCatalog.php](src/AvatarCatalog.php) owns the seed mapping and artwork choices for both the standalone renderer and the web service. Keep assignments stable once a catalogue is published. Publish alternative catalogues under distinct style names. Keep the built-in `comet` style read-only.
- [bin/analemma](bin/analemma) handles arguments, standard input and sample batches. Keep SVG output free of input strings and diagnostics. Preserve the refusal to overwrite files in batch mode.
- [assets/avatar/](assets/avatar/) contains the catalogue artwork. Retain the viewBox, pivot, cool grey fur, cheek tufts, dark mask and ear marking. Check new drawings at small sizes and in a circular crop. Use synthetic IDs in examples.
- [examples/](examples/) contains portraits from the original catalogue. Keep sample output in a temporary directory while testing.

## Maintain the service

- [The service guide](docs/Web-service.md) describes the image API, identity rules, configuration and deployment. Use `ANALEMMA_*` for project settings. Keep the public image routes independent of the installation hostname. Use isolated SQLite databases, the test mail transport and synthetic OIDC identities for tests.
- [The style format](docs/Styles.md) covers ZIP validation, SVG color variables and the [starter artwork](assets/starter/). Keep the sample downloadable and re-importable.
- Keep English and German translation catalogues in sync. Keep secrets, active mail templates, accounts and generated images out of Git.

## Check the change

Run `php -l` on changed PHP files, then `php tools/check.php` from this root. Run `composer check` and the [web checks](docs/Web-service.md#run-the-checks) for service changes. If the CLI changed, compare an argument with the same ID on standard input and try a small batch twice in a fresh directory. The second run must leave existing files intact. Keep the [README](README.md) and English usage examples in sync with behaviour.
