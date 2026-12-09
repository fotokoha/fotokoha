# Brand

The logo set lives in `assets/images/logo/`, so templates can reference the
files through AssetMapper, for example `asset('images/logo/fotokoha-symbol.svg')`.

| File | Use |
| --- | --- |
| `fotokoha-primary-horizontal.svg` | Primary logo, horizontal |
| `fotokoha-primary-stacked.svg` | Primary logo, stacked |
| `fotokoha-symbol.svg` | Symbol without the name |
| `fotokoha-wordmark.svg` | Name without the symbol |
| `fotokoha-app-icon.svg` | App icon on navy |
| `fotokoha-favicon.svg` | Simplified square icon |
| `fotokoha-monochrome.svg` | Single-colour version |
| `fotokoha-reverse.svg` | White version for navy backgrounds |

## Colours

| Name | Value |
| --- | --- |
| Deep Navy | `#142B3B` |
| Teal | `#168C88` |
| Coral | `#EF604C` |
| Golden | `#F2A51A` |
| White | `#FFFFFF` |

Claim: "Gemeinsam erinnern."

## Notes

- All files are scalable SVG vector files.
- The wordmark is editable SVG text with Arial/Helvetica as fallback, so it
  renders in whatever font the viewer has. Convert it to paths once the final
  typeface is chosen.
- The SVGs are redrawn vector interpretations of the original draft. They are
  not a trademark similarity or availability check.

## Use in the interface

- The header shows `fotokoha-symbol.svg` next to the name set as HTML text, so
  the name follows the colour scheme. The favicon is `fotokoha-favicon.svg`.
- Colours are defined once, as CSS variables at the top of
  `assets/styles/app.css`.
- Teal and Coral are too light for normal text on white (contrast about 4.1:1
  and 3.3:1). Text, buttons and links therefore use Navy or darkened tones
  (`#0f6b68` for links, `#b3301f` for destructive actions); the pure colours
  appear as accents. Golden is the focus ring in the dark scheme only, because
  it is too light on white.
