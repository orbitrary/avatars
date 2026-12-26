# Build an Orbit style

Try `/orbit/avatar.svg?seed=starlight-8`. [Orbit](../assets/orbit/) combines vector scenes with transparent PNG artwork. You can [download its ZIP](Styles.md#publish-a-copy), change individual layers and publish an editable copy such as `my-crew`. Analemma recognizes the format from the files. A renamed copy keeps the same drawing for the same seed until you change its layers.

## Choose a portrait

The [account editor](Web-service.md#accounts-and-pictures) offers 20 crew members, 30 backgrounds, two directions and two independent colors. Each of the six suits comes in its original finish and in graphite. Both finishes use the same two color masks. Choose **Clear visor**, **No helmet** or one of six reflections. The face remains visible through the tinted glass.

Each of the 96 suit and helmet combinations works with any of 12 objects and any of four suit extras. The hand belongs to the object. Select **No object** and **No extra** to leave both layers off. A few combinations to try in the editor are listed below.

| Crew member | Suit | Helmet and visor | Held object | Suit extra |
| --- | --- | --- | --- | --- |
| Lana | Lynx | Clear visor | No object | No extra |
| Comet | Lynx · Graphite | Aurora reflection | No object | Comet’s scarf |
| Pip | Apollo | Clear visor | Espresso | No extra |
| Mochi | Beacon | Clear visor | Crystal ball | No extra |
| Sol | Viper | No helmet | No object | Dress uniform |

The [image API](Web-service.md#image-api) supports SVG, PNG and JPEG for every style. An exported Orbit SVG includes all selected PNGs as data URLs. It works offline. The PNG details retain their native resolution when enlarged. Use PNG or JPEG with tools that remove embedded images. Generated portraits follow the usual cache rules.

## Render in PHP

After `composer install`, run the [PHP example](examples/orbit.php) from the project root. It fixes Comet, the Lynx suit, a transparent visor and the scarf. Change the seed for another background, direction and pair of colors. The example writes one image to standard output. PNG and JPEG require the [resvg executable](Web-service.md#run-locally).

~~~sh
php docs/examples/orbit.php sunrise svg > /tmp/crew.svg
php docs/examples/orbit.php sunrise png > /tmp/crew.png
php docs/examples/orbit.php sunrise jpg > /tmp/crew.jpg
~~~

Call `$pack->options()` to list the valid IDs. Call `$pack->draw($seed)` for a fully automatic SVG, or pass selected IDs in the second argument. These are PHP and editor options. The public image URL takes a seed or email digest and size. Account lookup and email normalization are part of the service, outside the example.

## Layer files

Keep the [archive limits](Styles.md#validation-and-changes) and folder names below. Each PNG must be static, square, at most 1024 × 1024 pixels and at most 1 MiB. Keep alpha where the layers underneath should remain visible. PNG metadata is removed during import. Each SVG must use the [static layer format](Styles.md#export-static-svg) and can use both [color variables](Styles.md#match-or-vary-colors). Leave out `data-pose` markers. Orbit mirrors the complete composition to change direction.

| Folder | Format | Minimum | Purpose |
| --- | --- | ---: | --- |
| [backgrounds](../assets/orbit/backgrounds/) | SVG | 10 | Full scene behind the crew |
| [bodies](../assets/orbit/bodies/) | PNG | 1 | Suit and helmet shell with transparent color areas |
| [primary](../assets/orbit/primary/) | PNG | 1 per suit | Luminance mask for color 1 |
| [secondary](../assets/orbit/secondary/) | PNG | 1 per suit | Luminance mask for color 2 |
| [frames](../assets/orbit/frames/) | SVG | 1 per suit | Helmet interior, glass opening and alignment guides |
| [faces](../assets/orbit/faces/) | PNG | 10 | Head and neck on a transparent square |
| [visors](../assets/orbit/visors/) | SVG | 1 | `clear.svg` for highlights, plus optional translucent reflections |
| [props](../assets/orbit/props/) | PNG | 10 | Glove and object as one layer |
| [specials](../assets/orbit/specials/) | SVG | 0 | Optional foreground detail such as the scarf |

Keep `bare` free in `visors/` and `none` free in `props/` and `specials/`. Those choices are built in. Replacing an individual file uses the usual **Manage assets** form. Add or remove a complete suit with a ZIP so all four files change together.

### Color a suit

Start with [the Lynx suit](../assets/orbit/bodies/lynx.png), [primary mask](../assets/orbit/primary/lynx.png), [secondary mask](../assets/orbit/secondary/lynx.png) and [frame](../assets/orbit/frames/lynx.svg). Use the same filename stem for all four. Keep their artwork aligned on a 1024 × 1024 canvas.

1. Paint two non-overlapping masks. White reveals the color and black hides it. Gray gives partial coverage. Cover the transparent color areas with the corresponding mask.
2. Keep the outlines, shadows, hardware and highlights in the suit PNG. Leave holes for the two colors and the visor. The renderer draws two masked SVG rectangles below the suit.
3. Put the opaque rear wall and far side of the helmet in the frame SVG. Leave the viewing area transparent so the background can show through the glass.

### Fit the helmet

Use `viewBox="0 0 1024 1024"`. The [Lynx frame](../assets/orbit/frames/lynx.svg) contains a hidden group with five guides. Set its opacity to one while editing. Restore zero before export. Keep the element IDs unique. Apply any transformations to the coordinates before export. The importer rejects `transform` attributes on the guides or their ancestors.

| Guide ID | Shape | How it is used |
| --- | --- | --- |
| `glass` | Closed path | Cuts the aperture and clips the helmet interior, face and reflections |
| `collar` | Open path | Trims the helmet off the suit and draws the neckline in front of the bare head |
| `port` | Rectangle | Fits any reflection and the shared glass highlights to the opening |
| `head` | Square | Fits a head inside the helmet |
| `bare` | Square | Positions the larger head without a helmet |

Use integer `x`, `y`, `width` and `height` in the canvas for each rectangle. Start paths with an absolute `M`, use absolute `L`, `H`, `V`, `Q`, `C` or `A` segments, and end only the glass outline with `Z`. The collar runs from the left shoulder to the right. Preview it with different heads.

Draw each reflection with a translucent center and curve the scene toward the rim. The renderer fits the reflection to the `port` rectangle, clips it to `glass` and adds the highlights from `clear.svg` on top.

The renderer places suit extras on the full canvas. It draws the hand last in a 509 × 509 square at (551, 515), cropping the right edge. Check both directions, a small circular crop and the full square before publishing.
