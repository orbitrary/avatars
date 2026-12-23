# Working on Avatars

This repository contains a standalone PHP avatar generator. Read [the guide](docs/Avatars.md) for the input rules and batch behaviour. Keep the public entry point `Orbitrary\Comet\Avatar::svg(string $seed)` usable without a framework, database or external service.

## Keep portraits stable

- [src/Avatar.php](src/Avatar.php) maps input bytes to features. Preserve the seed prefix, selection order, table lengths, indices and filenames. Appending a choice can reassign existing portraits if the divisor changes. Use a separate mapping for an intentional change.
- [tools/avatars/avatar.php](tools/avatars/avatar.php) handles arguments, standard input and sample batches. Keep SVG output free of input strings and diagnostics. Preserve the refusal to overwrite files in batch mode.
- [assets/avatar/](assets/avatar/) contains the 13 original faces. Retain the viewBox, pivot, cool grey fur, cheek tufts, dark mask and ear marking. Check new drawings at small sizes and in a circular crop. Use synthetic IDs in examples.
- [examples/](examples/) holds 250 reference images. Investigate differences before replacing any reference. Keep sample output in a temporary directory while testing.

## Check the change

Run `php -l` on changed PHP files, then `php tools/check.php` from this root. If the CLI changed, compare an argument with the same ID on standard input and try a small batch twice in a fresh directory. The second run must leave existing files intact. Keep the [README](README.md) and English usage examples in sync with behaviour.
