# Publish a style

Analemma supplies five read-only styles. Comet uses the [standalone renderer](Generator.md). Pilot, Sprout and Rover use the same SVG format as uploaded styles. Each has 108,000 layer combinations before color or pose selection. The administrator can [change visibility](Web-service.md#default-style-and-visibility) for every style and manage the artwork of custom styles.

## Customize Pilot

Try `/pilot/avatar.svg?seed=nova`. The [Pilot layers](../assets/starter/) combine six characters with 30 faces, 30 backgrounds and 20 props. Eight [head poses](#move-the-head-and-face-together) keep glasses, hats and headphones aligned. Clothing stays on the shoulders.

## Customize Sprout

Try `/sprout/avatar.svg?seed=nova`. The [Sprout layers](../assets/sprout/) combine a seedling, cactus, mushroom, sunflower, sea bloom or strawberry with 30 faces, 30 backgrounds and 20 containers. Eight poses move the plant and face together. The container stays level and uses both color variables. Keep the shared translation and scale on the plant, face and container groups when drawing new ones.

## Customize Rover

Try `/rover/avatar.svg?seed=nova`. The [Rover layers](../assets/rover/) combine a robotic dog, cat, rabbit, owl, turtle or axolotl with 30 expressions, 30 backgrounds and 20 finds. The head and optics move through eight poses. Keep the chassis and finds stationary.

## Customize Orbit

Try `/orbit/avatar.svg?seed=starlight-8`. [Orbit](Orbit.md) combines vector backgrounds and reflections with transparent PNGs for the crew, suits and held objects. Download the [Orbit layers](../assets/orbit/) to make a hybrid style. Each exported SVG contains all its PNGs. Bitmap detail stays at the original resolution when you enlarge the image.

## Publish a copy

1. [Sign in as the administrator](Web-service.md#first-administrator) and open `/admin`. Choose **Download ZIP** next to Pilot, Sprout, Rover, Orbit or any custom style. The download works even if the style is disabled. Comet has no ZIP export.
2. Unpack it and edit the layers. Keep the folders and file types for the chosen style. Zip them at the archive root or inside one shared directory. Finder's `.DS_Store` and `__MACOSX/` entries are ignored.
3. Enter a unique name such as `pilot-custom`, select the ZIP and publish it. Start with a lowercase ASCII letter. Use lowercase letters, digits, hyphens or underscores for the remaining characters, up to 48 characters total. The names `comet`, `pilot`, `sprout`, `rover` and `orbit` are reserved.
4. Open `/pilot-custom/avatar.svg?seed=nova` or select `pilot-custom` on the home page. Test small sizes and circular crops as well as a few different faces and props.

To package an original from a checkout with the `zip` command installed, run the matching command at the project root.

~~~sh
(cd assets/starter && zip -r /tmp/analemma-pilot.zip backgrounds bodies faces props)
(cd assets/sprout && zip -r /tmp/analemma-sprout.zip backgrounds bodies faces props)
(cd assets/rover && zip -r /tmp/analemma-rover.zip backgrounds bodies faces props)
(cd assets/orbit && zip -r /tmp/analemma-orbit.zip backgrounds bodies faces props frames primary secondary visors specials)
~~~

## Draw the layers

For SVG-only styles, the renderer draws one file from each folder in this order. A layer needs a square `viewBox` or equal numeric width and height. The starter uses `viewBox="0 0 512 512"`. The renderer scales each layer to the full canvas. Keep the other areas transparent.

| Folder | Minimum | Example |
| --- | ---: | --- |
| `backgrounds/` | 10 | [Orbit](../assets/starter/backgrounds/orbit.svg) |
| `bodies/` | 1 | [Pilot](../assets/starter/bodies/pilot.svg) |
| `faces/` | 10 | [Wink](../assets/starter/faces/wink.svg) |
| `props/` | 10 | [Scarf](../assets/starter/props/scarf.svg) |

### Plan the editor controls

An SVG-only ZIP supplies four layer selectors. The editor uses the filename without `.svg` as the choice ID. Use descriptive names such as `star-glasses.svg` for readable labels. When the pack uses pose markers or color variables, the corresponding extra controls appear automatically. An individual layer can use either variable, both or neither.

| Choice | Source | Automatic selection |
| --- | --- | --- |
| Background, body, face, prop | One file per folder | One independent draw for each folder in the order above |
| Pose | Any `data-pose` marker | One shared pose for all marked groups |
| Color 1 | `var(--color-1)` | One of 16 colors |
| Color 2 | `var(--color-2)` | A separate draw from the same 16 colors |

Choosing a value overrides only its own draw. For example, fixing a hat keeps the automatic face and shirt color. The [account editor](Web-service.md#accounts-and-pictures) stores the selected IDs and uses the seed for the rest.

### Match or vary colors

Write a literal such as `#192943` for a fixed color. Use `var(--color-1)` and `var(--color-2)` as the entire value of `fill`, `stroke`, `color` or `stop-color` for generated colors. Each seed selects two of the 16 palette entries independently, allowing all 256 ordered pairs. They can coincide. Repeat a variable in any layer to match exactly.

~~~xml
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">
  <g stroke="#192943" stroke-width="8">
    <path d="M170 364 Q256 419 342 364 L350 397 Q256 449 162 397Z" fill="var(--color-1)"/>
    <circle cx="256" cy="405" r="15" fill="var(--color-2)"/>
  </g>
</svg>
~~~

The band uses the same color as the starter shirt, the pin uses the second draw and the outline stays dark. The final SVG contains literal colors, so embedding it requires no CSS.

### Move the head and face together

Poses are optional. In a layer with `viewBox="0 0 512 512"`, add `data-pose="head"` to a group that should tilt around the neck at (256, 304). Use `data-pose="face"` for features that follow the same tilt and shift slightly within the head. All marked groups use the same seed-selected pose across the four files.

~~~xml
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">
  <g data-pose="head">
    <circle cx="256" cy="218" r="130" fill="#ffd1ab"/>
  </g>
  <g data-pose="face">
    <circle cx="201" cy="227" r="11" fill="#192943"/>
    <circle cx="311" cy="227" r="11" fill="#192943"/>
  </g>
</svg>
~~~

See the [headphones](../assets/starter/props/catband.svg) and [glasses](../assets/starter/props/glasses.svg) for examples. Keep marked groups separate so the rotation applies only once. The renderer replaces each marker with a static SVG transform. Put any additional transform on a child group. Unmarked artwork stays in place.

### Export static SVG

Use UTF-8 XML in the SVG namespace. Supported elements include groups, paths, rectangles, circles, ellipses, lines, polylines, polygons, titles, descriptions, definitions and linear or radial gradients with stops. Use presentation attributes. Keep gradient definitions and their `url(#id)` references in the same file. Each selected layer gets its own ID prefix.

Outline text and expand symbols before export. Remove editor metadata, external resources, stylesheets, inline CSS, scripts, event handlers, animation and document type declarations. See [SvgArtwork](../src/Style/SvgArtwork.php) for the accepted attributes. Profile SVGs must use fixed colors. The profile uploader also accepts the local masks, clipping paths and up to five embedded PNGs used by [Orbit](Orbit.md). External image references remain prohibited. The SVG files inside a style ZIP cannot embed images.

## Validation and changes

- Use `.svg` or [Orbit-specific `.png`](Orbit.md#layer-files) filenames with 1 to 80 ASCII letters, digits, underscores or hyphens before the extension. Start with a letter or digit.
- Upload an unencrypted ZIP up to 10 MiB. The limit is 256 files, 256 KiB per SVG, 1 MiB per PNG and 12 MiB total expanded artwork. Check the [PHP and web server limits](Web-service.md#deploy-analemma). Archive paths are checked and files are read in memory. Links, duplicate paths and unrelated files are rejected.
- The complete pack is checked before a single database write. A failed replacement leaves the published style intact. In the asset list, upload the same filename in the same folder to replace a layer. Choose another filename to add one. Removing a layer must leave the required minimum.
- Files are sorted by path before selection. ZIP ordering and timestamps have no effect. Editing, adding or removing layers can change existing avatars. A removed layer falls back to the automatic draw for that feature. To preserve existing drawings, publish a new edition under a separate name such as `pilot-v2`.
- Renaming a custom style updates the profiles using it and carries over the default and visibility set in administration. Explicit environment settings always refer to literal names. Deleting a style clears its references in profiles and saved settings. The previous named URL stops working in both cases. Download a copy before making changes.
