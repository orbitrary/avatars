# Publish a style

The built-in `comet` style uses the [standalone renderer](Generator.md) and is read-only. Each additional style has a name in its [public image URL](Web-service.md#image-api). To keep old links stable, publish a new edition as a separate style such as `pilot-v2`.

## Try the starter character

1. [Sign in as the administrator](Web-service.md#first-administrator) and open `/admin`. Download the example ZIP from the section for adding a style. It contains the [starter artwork](../assets/starter/) for a person with interchangeable faces, outfits and backgrounds.
2. Unpack it and edit the SVG files. Keep the four folders together. Zip them at the archive root or inside one shared directory. Finder's `.DS_Store` and `__MACOSX/` entries are ignored.
3. Enter a unique name such as `pilot`, select the ZIP and publish it. Start with a lowercase ASCII letter. Use lowercase letters, digits, hyphens or underscores for the remaining characters, up to 48 characters total.
4. Open `/pilot/avatar.svg?seed=nova` or select `pilot` on the home page. Test small sizes and circular crops as well as a few different faces and props.

To package the unmodified example from a checkout with the `zip` command installed, run the following at the project root.

~~~sh
(cd assets/starter && zip -r /tmp/analemma-pilot.zip backgrounds bodies faces props)
~~~

## Draw the layers

The renderer draws one file from each folder in this order. A layer needs a square `viewBox` or equal numeric width and height. The starter uses `viewBox="0 0 512 512"`. The renderer scales each layer to the full canvas. Keep the other areas transparent.

| Folder | Minimum | Example |
| --- | ---: | --- |
| `backgrounds/` | 10 | [Orbit](../assets/starter/backgrounds/orbit.svg) |
| `bodies/` | 1 | [Pilot](../assets/starter/bodies/pilot.svg) |
| `faces/` | 10 | [Wink](../assets/starter/faces/wink.svg) |
| `props/` | 10 | [Scarf](../assets/starter/props/scarf.svg) |

### Match or vary colors

Write a literal such as `#192943` for a fixed color. Use `var(--color-1)` and `var(--color-2)` as the entire value of `fill`, `stroke`, `color` or `stop-color` for generated colors. Each seed selects two palette entries independently. They can coincide. Repeat a variable in any layer to match exactly.

~~~xml
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">
  <g stroke="#192943" stroke-width="8">
    <path d="M170 364 Q256 419 342 364 L350 397 Q256 449 162 397Z" fill="var(--color-1)"/>
    <circle cx="256" cy="405" r="15" fill="var(--color-2)"/>
  </g>
</svg>
~~~

The band uses the same color as the starter shirt, the pin uses the second draw and the outline stays dark. The final SVG contains literal colors, so embedding it requires no CSS.

### Export static SVG

Use UTF-8 XML in the SVG namespace. Supported elements include groups, paths, rectangles, circles, ellipses, lines, polylines, polygons, titles, descriptions, definitions and linear or radial gradients with stops. Use presentation attributes. Keep gradient definitions and their `url(#id)` references in the same file. Each selected layer gets its own ID prefix.

Outline text and expand symbols before export. Remove editor metadata, external resources, stylesheets, inline CSS, scripts, event handlers, animation and document type declarations. See [SvgArtwork](../src/Style/SvgArtwork.php) for the accepted attributes. The same static subset applies to uploaded profile SVGs, which must use fixed colors.

## Validation and changes

- Use `.svg` filenames with 1 to 80 ASCII letters, digits, underscores or hyphens before the extension. Start with a letter or digit.
- Upload an unencrypted ZIP up to 4 MiB. The limit is 256 SVG files, 256 KiB per SVG and 8 MiB total expanded artwork. Archive paths are checked and files are read in memory. Links, duplicate paths and unrelated files are rejected.
- The complete pack is checked before a single database write. A failed replacement leaves the published style intact. In the asset list, upload the same filename in the same folder to replace a layer. Choose another filename to add one. Removing a layer must leave the required minimum.
- Files are sorted by path before selection. ZIP ordering and timestamps have no effect. Editing, adding or removing layers can change existing avatars. Renaming or deleting a style removes its previous URL. Download a copy before making changes.
