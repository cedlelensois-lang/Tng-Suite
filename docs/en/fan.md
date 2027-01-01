# Fan / kinship wheel

Ancestors, descendants or mixed wheel, interactive (zoom, pan, PDF or PNG export). The page has two sections: **Generate a wheel** (preview + shortcode to copy) and **Settings** (default values).

## In the admin

Menu **TNG Suite > Trees & visualisations**, sections **Fan chart: generate a wheel** and **Fan chart: settings**.

![Fan / kinship wheel](../images/fan.png)

## Module settings

| Setting | Effect |
|---|---|
| Default starting person | TNG ID used when `person` is not given. |
| Type / Generations | Ancestors, descendants or mixed; number of generations (ancestors up to 12, descendants up to the configured cap). |
| Shape / Height | Full circle, three quarters or half circle; height in pixels. |
| Colouring / Style / Palette | By generation, branch or sex; light tint or solid; palette (Rainbow, Classic, Pastel, Vivid, Colour-blind, Blues, Earth, Greys, plus 10 genealogy palettes: Sepia, Heritage, Autumn, Sunset, Coast, Spring, Shades of green / red / purple, Blue and pink — the last is made for colouring “by sex”: its first two colours are used for men and women; the shades suit “by generation”) or custom palette. |
| Content: dates, places, first names, text style, spouses, zoom, unknown ancestors | Years / full dates / none; places (none, town, full); first name or all; symbols (° †) or letters (B: D: M:); spouses; text that gets richer when zooming; empty slots for unknown ancestors. |
| Who can see the chart | Everyone, logged-in users or administrators. |
| Cache (minutes) | How long wheel data is cached (30 by default). |

## Shortcodes

```
[tng_fan person="I1" asc="6"]
```

Ancestors wheel over 6 generations.

```
[tng_fan person="I1" mode="mixed" asc="4" desc="3" shape="half"]
```

Mixed half-circle wheel.

```
[tng_roue person="I1"]
```

French alias of `[tng_fan]`.

### Attributes

| Attribute | Values | Default | Role |
|---|---|---|---|
| person | I1 | setting | Starting person (required if there is no default). |
| tree | tree ID | General | Tree (gedcom). |
| mode | ancestors, descendants, mixed | setting | Wheel type. |
| asc / desc | 1–12 / 1–cap | setting | Ancestor / descendant generations. |
| shape | full, three, half | setting | Full circle, three quarters, half circle. |
| color | generation, branch, sex | setting | Colouring mode. |
| style | tint, solid | setting | Light tint or solid colour. |
| palette | palette id or `custom` | setting | Colour palette. |
| colors | `#aabbcc,#112233…` | (empty) | Forced colours (up to 12), take priority over the palette. |
| dates | years, full, none | setting | Date format. |
| places | none, commune, full | setting | Places displayed. |
| spouses | 1 / 0 | setting | Show spouses. |
| living | default, hide, show | default | `hide` hides living people; `show` displays them only if General allows it. |
| zoomdetail | 1 / 0 | setting | Richer text when zooming. |
| nicknames | 1 / 0 | setting | Shows the TNG nickname in brackets right after the surname (“MALVACHE (Titi) Jean”); ignored if it is just one of the first names. Also in the panel (“Nicknames” tick-box) and in the PDF/PNG export. |
| labels | symbols, letters | setting | Symbols (° †) or letters. |
| pdf | 1 / 0 | 1 | Export button (PDF or PNG). |
| tabs | 1 / 0 | 1 | `0` hides only the three buttons Ancestor / Descendant / Mixed wheel (the rest of the bar stays). |
| controls | 1 / 0 | 1 | Top bar (wheel types, back, export, options) and options panel; `0` = the wheel alone, with zoom. |
| height | pixels | setting | Wheel height. |
| class | CSS class | (empty) | CSS class added to the container. |

## Usage

1. Section “Generate a wheel”: choose the person, type, generations, colours and content, then click **Generate the wheel**.
2. Check the preview, then copy the shortcode shown under the button.
3. Paste it in a page. Default values are set in the Settings section.

## Notes

- Export: the **Export as PDF or PNG** button opens a dialog with the **output format** (vector PDF or PNG), the sheet size (fit to text, **maximum size**, automatic, A4 to A0), the orientation and the content (**complete** by default: full dates and places; or as in the chart settings). Each box's text is scaled down to fit, down to 0.4 pt: in the narrow outer generations it is complete but tiny, to be read by zooming in the **PDF** (vector, unlimited zoom). The dialog shows how many boxes have readable text (4 pt or more). A PNG is limited in pixels and cannot show that detail: prefer the PDF for a large wheel. **PNG** is an image: pick the resolution (150, 200 — recommended — or 300 dpi) and a white or **transparent** background (tick-box). If the requested size exceeds the browser’s image limit, the resolution is reduced automatically and a message says so. The PNG is built in the browser: nothing is sent to the server.
- `living="show"` has no effect if “Always hide” is chosen in **General**.
- If access is restricted (logged-in / administrators), other visitors see a message instead of the chart.
- Results are cached; after a change in TNG, use **General > Maintenance > Flush caches** to see it immediately.

## Other displays: Constellation, interactive tree, migration map

All three share the module’s access setting, privacy (living / private), cache and connection. Their default palette is **Blue and pink** (change it with `palette` or `colors`).

### “Constellation” model (`[tng_fan model="constellation"]`)

The fan chart can be shown as a **radial tree**: the person in the centre, their ancestors as curved branches, each branch getting a sector proportional to the number of known ancestors it carries. The **Fan chart / Constellation** buttons in the bar (or the “Model” list in the panel) switch between the two. In this model only ancestors are drawn (no descendants or spouses) and PDF/PNG export is not offered.

| Attribute | Values | Default | Purpose |
|---|---|---|---|
| model | fan, constellation | fan | Display model at start. |
| ccolor | side, grandparent, sex, generation | side | Lines: paternal / maternal side (blue / pink by default), the four grandparents, sex, or generation. |
| cpalette | palette id | bluepink | Constellation palette (same palettes as the fan chart). |

- **Dashed** links mark a parent-child link flagged in TNG (the father’s or mother’s “relationship” columns: adopted, probable, etc.; only empty, “birth” or “natural” counts as a normal link).
- Names appear when zooming, where there is room.

### Interactive tree (`[tng_explorer person="I1"]`, alias `[arbre_interactif]`)

The central person is in the middle, their parents above, their children below. A **“+N”** pill shows how many ancestors (above) or descendants (below) are hidden behind a person: a click **unfolds the branch** (data is loaded on demand), a second click folds it back (**“−”**). On each card, **◎** re-centres the tree on that person and **↗** opens their TNG page; the search box and the “Back” button let you start elsewhere. The marriage year is shown between the two parents; the card colour follows sex.

| Attribute | Values | Default | Purpose |
|---|---|---|---|
| person | TNG id | module setting | Starting person. |
| open | 0 to 3 | 1 | Ancestor levels open at start. |
| palette / colors | palette or colours | bluepink | Colours (man, woman). |
| dates | years, full | years | Years or full dates. |
| nicknames | 1 / 0 | 1 | Show the TNG nickname. |
| search | 1 / 0 | 1 | Search box. |
| living, tree, height, class | | | As for the fan chart. |

The descendants of a hidden living person are not revealed (no pill).

### Migration map (`[tng_migrations person="I1"]`, alias `[carte_migrations]`)

A map (Leaflet, same base map as the Heatmap): **search for a person** and see the path of their ancestors (birth or baptism, marriages, death or burial), optionally with their **spouse** and **children** (checkboxes). Places are **circles** (the number of people is written inside; nearby places merge: “Oran and 2 others”) and movements are **curved arrows coloured by branch** (paternal blue, maternal pink with the default palette). The map has −, +, “Full view” buttons and a legend. Below it, the list of **branches** (“Where the family comes from”): click one to follow it, click a circle to see who lived there.

| Attribute | Values | Default | Purpose |
|---|---|---|---|
| person | TNG id | module setting | Starting person. |
| asc | 1 to 12 | 6 | Ancestor generations followed. |
| lines | 1 to 3 | 2 | Branches: 1 = 2 (father, mother), 2 = 4 (grandparents), 3 = 8. |
| spouses / children | 0 or 1 | 0 | “Spouse” / “Children” boxes ticked at start. |
| search | 0 or 1 | 1 | Search field to pick another person. |
| palette / colors | palette or colours | bluepink | Branch colours. |
| provider | esri_gray, osm, osm_fr, opentopo, esri_street, esri_topo, esri_imagery, esri_ocean | Heatmap setting | Base map. |
| living, tree, height, class | | | As for the fan chart. |

- Only places with **coordinates** in TNG’s places table are drawn; the panel says how many places have none, and administrators see the list (to geocode in TNG).
- Hidden living or private people are not drawn.

### Person events map (`[tng_events_map person="I1"]`, alias `[carte_evenements]`)

The map of **one person**: each event has an **icon** (★ birth, drop baptism, heart marriage, house residence, cross death, tombstone burial, figure child’s birth) and the places are joined, in time order, by an arrowed **path** (blue to pink with the default palette). Next to it, the chronological list of events: click one to centre the map on its place. Type filter buttons, a “Path” checkbox and a “Play” button (step by step) complete the display.

| Attribute | Values | Default | Purpose |
|---|---|---|---|
| person | TNG id | module setting | Person shown. |
| children | 0 or 1 | 0 | Adds the children’s births. |
| lines | 0 or 1 | 1 | Draws the path between places. |
| search | 0 or 1 | 1 | Search field to pick another person. |
| provider, living, tree, height, class | | | As for the migration map. |

- Events read: birth, baptism, marriages (with the spouse’s name), death, burial; **all other TNG events** (residence, occupation, military service, divorce, census, emigration, etc.) that have **both a date and a place**, for the person and their families; events missing a date or a place are ignored. Each type has its own filter button. The event’s **cause** (death, etc.) and its **notes** (except TNG’s secret notes) are shown in the list; notes are shortened to 500 characters. Only places with coordinates are placed; the others stay in the list (“not placed”).
- A hidden living or private person is not shown.

---
[← Modules guide](README.md)
