# Bloom theme (Part 4): the Get Started page

A small custom **block theme**, built from scratch: no page builder, no parent theme. It contains the
Get Started page with the `[bloom_intake]` form from Part 1. Needs WordPress 6.6+ and PHP 8.1+.

- **SEO, AEO and GEO notes:** [SEO-AEO.md](SEO-AEO.md)
- **Lighthouse mobile: 100** for Performance, Accessibility, Best Practices and SEO
  ([report](docs/lighthouse-mobile.report.html), run on the local site).
- **Mobile screenshots:** [full page](docs/mobile-full-page.jpg), [first screen](docs/mobile-viewport.jpg)

## Designed to get the enquiry

The page has one job: get a free intro call requested.

- **The form sits beside the headline.** On a laptop, the promise, the photo and the whole form,
  button included, fit on the first screen. On a phone, a button jumps to it.
- **One main action, repeated.** Every rose-coloured button requests a call. The phone number stays in
  the header while scrolling, for people who'd rather ring.
- **The button says what you get:** "Request my free call" instead of "Send".
- **Below the form, it answers the doubts:** what happens next, what Bloom helps with, then common
  questions.
- **No invented proof.** There are no reviews, ratings or client numbers, because Bloom has none.
  Service facts come from `ai-agent/knowledge.md`.

## How the brief's requirements are met

| Requirement | Where |
|---|---|
| Hero with one H1 and an optimised image | `patterns/get-started-hero.php`. AVIF, WebP or JPEG at four sizes, with the space reserved. |
| Intro answering "How do I get started with Bloom?" | The three sentences under the H1. |
| The `[bloom_intake]` form | The page's own content, shown in the hero card. |
| 4–5 questions and answers | `patterns/get-started-faq.php`: five, always visible. |
| Footer with name, address and phone | `patterns/footer.php` |
| Easy for older visitors | 19 px text, strong contrast, 56 px main buttons, visible focus ring, click-to-call. |
| Search-ready | Title, meta description, Open Graph tags and JSON-LD in `functions.php`. |

The business details and FAQ are defined once in `functions.php`. The page and the JSON-LD both use
them, so they can't disagree.

## Decisions and assumptions

1. **The street address is fictional** (12 Garden Lane, Bloomfield North NSW 2000), because the
   knowledge base has none.
2. **Photos are stock photos,** not Bloom's clients or staff. Both are free under the
   [Unsplash License](https://unsplash.com/license):
   [tea at the table](https://unsplash.com/photos/vDn_nPp5Xhc) by Age Cymru and
   [in the kitchen](https://unsplash.com/photos/ddKBuWekZr0) by CDC. Replace them with real ones
   before launch: `python3 tools/build-images.py photo.jpg hero 3:2`.
3. **One web font,** Platypi (SIL Open Font License), for headings only. It's served from the theme.
   Body text uses the visitor's own system font.
4. **The theme only restyles the form.** It also rewords two of the plugin's translatable texts (the
   button and the phone hint). The plugin itself isn't changed.
5. **Google shows FAQ rich results only for government and health sites.** The FAQ markup is there so
   search engines and AI tools can read the answers.

## Before going live

- Set long cache lifetimes for images, CSS and JS.
- Don't full-page cache this page: the form's security token expires.

## Local development

`docker compose up -d`, then `docker compose run --rm cli wp theme activate bloom`. The page is at
<http://localhost:8090/get-started/>.
