# Visual Page Builder Plugin — Changelog

## [1.0.1] — 2026-11-30

- **Preview scrolling** — the live preview no longer jumps to the top and scrolls back down after every edit.
- **Wide and full width** — blocks set to wide or full width now break out of the theme's content column instead of staying inside it.
- **Output escaping** — block attributes now go through the core escaping helper instead of a bare PHP call.
- **Content list block** — a new "Data" block lists items of any content type, custom ones included, filtered by category or tag, as cards, a list, image and text rows or a grid of boxes.
- **Content record block** — a new block shows one existing page, article, project or custom item as a section, so a record edited once is updated on every page that shows it.
- **Reusable layout block** — a new block shows the sections of another layout, so a group of blocks can be shared across pages.
- **Fill blocks from a record** — any block with text, image or link fields can now fill its empty fields from a chosen record, with an optional field mapping to custom fields.
- **Custom content types** — layouts can now be built for items of custom content types, with their own tab in the builder list.
