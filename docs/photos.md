# Photos

The site's photos live in `public/img/` as WebP files, resized to the widths the pages show them. They were made from the originals in `WS10LANGRIO/` (that folder is never uploaded to Vercel).

| File | Where it shows |
|---|---|
| `hero.webp`, `hero-768.webp` | Home page hero (phone-size version for small screens) |
| `page-schedules*.webp` | Schedules and Fleet page headers |
| `page-about*.webp` | About page header, home call-to-action |
| `page-contact*.webp` | Contact page header |
| `page-help*.webp` | Passenger Help page |
| `page-dashboard*.webp` | Passenger dashboard banner |
| `feature-*.webp` | "How it works", About, Fleet and Contact sections |
| `route-<port>.webp` | Route cards and the passenger "Where to next?" list, named after the destination port |
| `boat-<boat-name>.webp` | Each boat's photo (set per boat in Admin > Boats) |
| `island-*.webp` | About page, Explore Caluya |
| `story-aerial.webp` | About page story |

## Adding a photo

1. Export it as WebP (or JPG), about 1400 px wide for headers and 800 px for cards, under 200 KB.
2. Name it like the others: lowercase, dashes for spaces. A new boat photo must start with `boat-` to appear in the Admin > Boats photo list. A new port's route photo is `route-<port-name>.webp`.
3. Put it in `public/img/`.
4. Raise `ASSET_V` in `src/helpers.php` by one when you replace an existing file, because browsers cache images for a year.

Any photo slot without a file shows a blue boat mark, so nothing looks broken.
