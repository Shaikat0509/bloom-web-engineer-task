# Bloom theme (Part 4): the Get Started page

A small custom **block theme**, built from scratch with no page builder and no parent theme. It
contains the "Get Started" page for Bloom Home Services, with the `[bloom_intake]` form from Part 1.

- **Requires:** WordPress 6.6+ and PHP 8.1+. Tested on WordPress 7.1.5 with PHP 8.1.
- **SEO/AEO/GEO notes:** [SEO-AEO.md](SEO-AEO.md) (under 200 words).

## Result

**Lighthouse mobile** (Lighthouse 13.7.0, simulated slow 4G and a slowed-down phone CPU,
local Docker site):

| Performance | Accessibility | Best Practices | SEO |
|:-:|:-:|:-:|:-:|
| **100** | **100** | **100** | **100** |

| Measure | Result |
|---|---|
| First Contentful Paint | 0.9 s |
| Largest Contentful Paint | 1.1 s |
| Total Blocking Time | 0 ms |
| Cumulative Layout Shift | 0 |
| Speed Index | 0.9 s |

- **Report:** [docs/lighthouse-mobile.report.html](docs/lighthouse-mobile.report.html)
- **Mobile screenshots:** [full page](docs/mobile-full-page.jpg) and
  [first screen](docs/mobile-viewport.jpg)

**About the first run:** the very first run after starting the site scored 82 on Performance.
That was 831 ms of main-thread work that Lighthouse couldn't attribute to any script, which
happens on a cold start. Three repeat runs all scored 100 with 0 ms blocking time. The saved
report is from a repeat run.

## What's on the page

| Requirement | How it's met |
|---|---|
| Hero with one H1 and an optimised image | `patterns/get-started-hero.php`. It's the only H1 on the page; the site name in the header is a `<p>`. The image is a `<picture>` with AVIF, then WebP, then JPEG, at 480/800/1200/1600 px widths, using `srcset` and `sizes`. The browser picks the size it needs: Lighthouse's emulated phone loaded the 22 KB 800 px AVIF, and the smallest file is a 13 KB 480 px AVIF. It has `width`/`height` attributes (no layout jump) and `fetchpriority="high"`, and isn't lazy-loaded because it's the largest element. |
| Intro that answers "How do I get started with Bloom?" | The two sentences right under the H1: fill in the form or call to book a free 20-minute intro call; a Care Adviser checks your needs and funding, you agree a care plan, and services usually start within 1–2 weeks. |
| The `[bloom_intake]` form | The page's own content (`post-content`) holds the shortcode, inside the "Request your free intro call" section (`#enquiry`). The plugin sees the shortcode in the page content, so it loads its CSS and JavaScript only on this page. |
| 4–5 common questions | `patterns/get-started-faq.php`: 5 questions as H3s with answers that are always visible (no accordion to open). |
| Footer with name, address and phone | `patterns/footer.php`, using `<address>` and a click-to-call link. It also shows the office hours and "In an emergency, call 000". |
| Mobile-first and fast | System fonts (nothing to download, so no font swap), one 2 KB theme stylesheet, no theme JavaScript, the emoji script removed, and a responsive hero. Layout shift is 0. |
| Easy for older visitors | 19 px body text and up to 52 px headings. Text contrast is 17.4:1, and the green buttons and links are 7.7:1 on white (both above the AAA level of 7:1). Buttons are at least 52 px tall, every focusable element has a thick blue focus ring, and the phone number appears as a click-to-call link in the header, the hero, the FAQ and the footer. |
| Search-ready | Title, meta description, canonical and Open Graph tags, a clean H1 → H2 → H3 outline, and JSON-LD (see below). |

### Structured data (JSON-LD)
One `@graph` block, printed only on the Get Started page by `functions.php`:

- **`LocalBusiness`:** name, phone, address, opening hours, and `areaServed` (the three
  suburbs from the knowledge base).
- **`WebSite`:** the site, published by the business.
- **`WebPage` + `FAQPage`:** the page itself, with the five questions and answers as
  `mainEntity`.

**One source of truth:** the business details (`bloom_theme_business()`) and the FAQ
(`bloom_theme_faqs()`) are PHP arrays in `functions.php`. The visible page, the footer and the
JSON-LD all read from them, so the structured data can never drift from what visitors see.

Google currently shows FAQ rich results only for government and health sites. I added
`FAQPage` anyway, so search engines and AI tools can read the questions and answers directly.

## Decisions and assumptions

1. **Built from scratch, not as a child theme.** Twenty Twenty-Five would bring its own font
   files and a lot of CSS this page doesn't need. A small theme is faster, and every line can
   be explained.
2. **The street address is a fictional placeholder:** *12 Garden Lane, Bloomfield North NSW
   2000*. The knowledge base gives the phone number and service areas but no address. The
   state and postcode are also assumed. Replace them in `bloom_theme_business()`.
3. **The hero image is generated, not a photo.** The test pack has no images, so
   `tools/make-placeholder-hero.py` draws an original illustration (a home with a flowering
   garden), with no licence issues. `tools/build-hero-images.py` turns any source picture into
   the 12 responsive files. To use a real photo, run
   `python3 tools/build-hero-images.py photo.jpg`. The source PNG is git-ignored because it can
   be regenerated.
4. **Page content lives in the theme, not the database.** The hero and FAQ are theme patterns
   used by `templates/page-get-started.html`, so they're version-controlled and reviewable. The
   page itself only contains the form shortcode. Editors can still change the template in the
   Site Editor.
5. **The FAQ answers come only from `ai-agent/knowledge.md`.** No invented prices, services or
   areas. The cost question says costs depend on the care plan and are explained on the free
   call, as the knowledge base says.
6. **The FAQ is always visible, not an accordion.** Older visitors don't have to discover that
   they need to click, and every answer is visible text on the page.
7. **The intake form keeps the plugin's look.** The brief says the form doesn't need
   redesigning. The theme only restyles the Send button to match its other buttons.
8. **Phone in JSON-LD:** `+61-1800-160-401` (international format). Links use `tel:1800160401`,
   which dials from any Australian phone.
9. **The meta description comes from the page Excerpt** (support for it is turned on for pages),
   with a built-in default, so editors can change it without code.

## Production notes
- Serve the theme's images, CSS and JS with long cache lifetimes. Lighthouse flagged "Use
  efficient cache lifetimes" because the local Docker server sends no cache headers. File
  URLs carry `?ver=` versions, so long caching is safe.
- Exclude this page from full-page caching (the form's security token expires; see the plugin
  README).
- Swap in a real photo and the real address before going live.

## Files

```
bloom-theme/
├── style.css                  theme header + the few rules theme.json can't express
├── theme.json                 colours, type scale, spacing, button styles (no default palettes)
├── functions.php              business data, FAQ data, meta/OG tags, JSON-LD, clean-ups
├── templates/                 index, page, single, 404, page-get-started
├── parts/                     header, footer (each loads its pattern)
├── patterns/                  header, footer, get-started-hero, get-started-faq
├── assets/images/             hero-{480,800,1200,1600}.{avif,webp,jpg}
├── tools/                     make-placeholder-hero.py, build-hero-images.py
├── docs/                      Lighthouse report and mobile screenshots
└── SEO-AEO.md
```

## Local development
The repo's `docker-compose.yml` mounts this folder as `wp-content/themes/bloom`. Start the site
with `docker compose up -d`, then run `docker compose run --rm cli wp theme activate bloom`.
The page is at <http://localhost:8090/get-started/>.
