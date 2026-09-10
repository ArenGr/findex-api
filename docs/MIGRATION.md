# Findex migration

The old Laravel/Blade application at `../findex-back` is live and is the source
of truth until cutover. It is **read-only reference material**: behaviour,
design, URLs, validation rules and data. Nothing in this migration edits it.

Full analysis, URL inventory, risk register and feature ordering:
https://claude.ai/code/artifact/459908f8-5668-4ee0-a5e1-37255ad68eec

## Where things live

```
~/Desktop/findex/
  findex-back/    OLD — Laravel 13 + Blade + Alpine. Live. Do not edit.
  findex-api/     NEW — Laravel REST API.
  findex-front/   NEW — Nuxt frontend.
```

The old project keeps the `findex-back` directory name it already had; the new
API is `findex-api` so nothing about the live application had to move.

## Databases

| Database     | Owner            | Notes                                  |
|--------------|------------------|----------------------------------------|
| `findex`     | old application  | Live. Read-only from the new code.     |
| `findex_new` | new API          | Clean migrations, populated by import.  |

`php artisan import:legacy-rates` copies reference and rate data across. It is
idempotent and touches no personal data at all, which is why it was the right
first import to write.

## Feature order

1. ~~Foundations~~ — done
2. ~~Rates: `/rates/{currency}`~~ — done, the reference implementation
3. ~~Rates: `/rates` board and the home widget~~ — done
4. ~~Organizations — directory, profile, branches, reviews, compare, category
   landings~~ — done
5. ~~Articles~~ — done
6. ~~Banks and mortgages~~ — done (mortgages fully; the other product
   categories are placeholder pages, as they are on the old site) — hub, categories, calculator
7. ~~Travel~~ — the marketplace loop is closed: fan-out, the agency's token
   page, quoting and declining, offers, choosing, closing. Outstanding:
   notification delivery (Telegram/mail, step 12), offer attachments,
   destination alerts, voice fill, reminders, review prompts, `/tourism/mine`
8. ~~Exchange marketplace~~ — request, fan-out, office quoting, comparing,
   accepting, outcome. Outstanding: notification delivery, `/exchange/mine`,
   the resend-link flow, reminders
9. ~~Auto insurance~~ — request, pricing, results, expressing interest.
   Outstanding: the live pricing source (see below)
10. Accounts — login, OAuth, verification, rate alerts, API keys
11. Organization and writer dashboards
12. Scrapers, jobs, scheduler, Telegram, Viber, widgets, admin

## Rules

- Never edit the old project.
- Inspect the old implementation before writing the new one. The old codebase is
  unusually well commented and most non-obvious decisions have their reasoning
  attached — read the comment before deciding it is wrong.
- Preserve public URLs. A change needs a stated reason, an SEO assessment and a
  301.
- Preserve behaviour and design. Only the travel hero and the travel wizard are
  approved redesigns.
- Every migrated page is compared against the old one for content, behaviour,
  responsive layout, SEO and visual accuracy before it counts as done.

## Two things that will not move to Nuxt

**Filament admin** (15 resources) is Blade/Livewire. It stays mounted on the API
application — an internal tool served by the API host is a legitimate permanent
home, and rebuilding 15 admin screens buys nothing.

**`/widgets/{type}`** is HTML embedded on partner sites at URLs we published. It
stays on the backend at the same path so existing embed codes keep working.

## Verified against the old schema

- `currency_rates`'s unique key **was** correctly widened to include
  `rate_type` (`2024_01_01_000010`). No latent bug there.
- The ruble is stored as `RUR` in the old schema. The new one uses ISO `RUB` and
  folds the legacy spelling in at the import.
- Legacy rate history hangs off `currency_rate_id`, so deleting a rate row takes
  its history with it. The new table carries organization, currency and type on
  each row instead.
- `(organization_id, name)` is **not** unique on branches — the legacy data has
  one organization with two branches of the same name at different addresses.
  `(organization_id, name, address)` is unique across all 299 rows and is the
  key the new schema and the import use.

## What `import:legacy-rates` deliberately does not copy

It touches reference data and published rates only, and there is no personal
data anywhere in its path. That is the property that makes it safe to run
against production on any machine, and it is worth keeping.

Reviews are the first table that breaks it — they carry a guest's name and an
account id. The old database has none yet, so nothing is lost today, but when
there are some they need a separate import that scrubs as it copies, not an
extra method on this command. Same for quote requests, alerts and users when
those domains are migrated.

Writers and articles are out for the same reason — a writer row is a person,
and articles carry a `reviewed_by` pointing at a staff account. The old
database has one writer and **zero articles**, so the articles feature has
never had published content; the migrated pages were verified against
temporarily seeded rows, which were removed afterwards.

## URLs added, not changed

`/{locale}/articles` is **new**. The old site published articles at
`/articles/{slug}` but had no index — they were reachable only from a strip on
the home page, so anything that fell off the end of that strip was effectively
unlinked. Nothing lived at this path before, so no redirect is needed; every
article now has a permanent internal link.

## SEO fixed while migrating

An article is written in one language and never translated, but every locale
prefix serves it — so the same words were reachable at `/hy/...`, `/en/...` and
`/ru/...`. The old site emitted a self-referencing canonical and a full hreflang
set on each, which told crawlers three separate pages existed and that
translations were available. The migrated page points every prefix at the
article's own language and emits no alternates.

## SEO infrastructure

`robots.txt` and `sitemap.xml` are generated by the Nuxt server, not static
files. The old site had a bare allow-all robots and no sitemap at all — for a
site whose value is a few hundred indexable comparison pages, the sitemap was
the largest single thing missing from its SEO.

The sitemap is built from the API at request time, so a currency, organization,
article or product category that appears in the data appears in it without
anybody remembering to add it. Every URL carries its full hreflang set. Each
source is allowed to fail on its own: a sitemap missing a section is better
than one that returns a 500.

Note that Nuxt's starter template ships `public/robots.txt`, and static files
win over server routes — it has to be deleted for a generated one to serve.

## A trap in the i18n layer, worth knowing about

Two things about vue-i18n cost real time here, and both fail quietly:

- **`@` is syntax.** vue-i18n reads it as the start of a linked message
  reference. An email address in the copy is therefore a compile error that
  does not throw — it takes the rest of the message file with it. Three contact
  addresses silently emptied an unrelated namespace. Literal `@` must be
  written `{'@'}`.
- **`rt()` takes a message node, not a key.** `rt('faq.questions.0.title')`
  reads perfectly plausibly and returns the string `"faq.questions.0.title"`.
  Six pages shipped that way. `useMessages()` in the frontend wraps `tm()`/`rt()`
  so lists and groups are read one way.

## The duplicate ranker, resolved

The old `/banks/mortgages` ranked twice, in two languages:

- `App\Services\MortgageComparison` (PHP) ranked for the market benchmark —
  APR over nominal, badges, promo expiry, source tier, staleness.
- `resources/js/mortgage-table.js` re-ranked the table live as the visitor
  changed their scenario, from a simpler rule set that knew none of that, plus
  one rule the PHP did not have: only a bank's cheapest qualifying offer was
  shown.

The Blade template carried a third copy of the maths so the first paint matched,
with a comment warning that any change had to be made in all of them.

There is now one ranker, in the API. The frontend sends a scenario and draws
what comes back. The "best per organization" rule was the good half of the
duplicate and is kept, on by default and switchable off for a partner
integration that wants every variant.

## Exchange is the same shape as travel, with three differences worth knowing

- **It is measured in minutes.** An office holds a rate for fifteen minutes to
  an hour against a market that moves during the day, so a request expires
  within the hour, the office page counts down, and the requester's page polls
  while it is live.
- **Offices are letters until one is accepted.** An office bidding against "B"
  is bidding against the market; one bidding against a named competitor is
  bidding against a signboard. The name is revealed only on the accepted offer.
- **Best is not highest.** Selling foreign currency the largest number wins;
  buying it the smallest does — the same asymmetry the rate board turns on, and
  the reason "best offer" cannot be a plain `max()`. Both directions are tested.

Only exchange offices are asked, not every organization publishing rates: a
bank's counter rate is set centrally and a branch cannot renegotiate it, so
asking one is asking a question nobody there can answer.

## Viber is out of scope

Dropped at the client's request. The old application carries
`users.viber_chat_id`, `rate_alerts.viber_chat_id` and `app/Services/Viber/`;
none of it is migrated, and the rate-alerts schema should not carry those
columns when it lands.

## Insurance pricing is not connected yet, deliberately

Compulsory motor TPL is priced against the Motor Insurers' Bureau, so a single
upstream prices the whole market rather than one call per insurer. That upstream
is Sil Insurance's calculator, and reaching it means `action=contract` against
their `draft.php` — which **creates a draft contract on their side** using
somebody's plate, ID number and bank account.

That is not something to port blind during a migration and leave untested, so
it moves with the other outbound integrations. `MarketQuoteSource` is the seam;
`UnavailableMarketQuoteSource` is bound by default and reports unavailable
rather than returning an empty premium set — six insurers who all appear to
have declined would be a lie about six businesses.

The old integration was working as of 21 August 2026 (18 real premiums in the
database), and its insurer-id mapping is forensic work that must be carried
across exactly: a wrong slug would publish one insurer's premium under another
insurer's name.

## What is never stored, and how that is enforced

The vehicle owner's ID number and the bank account number one insurer demands
are inputs to a lookup and nothing more. There are no columns for them, and
`RedactsSensitiveValues` closes every route by which a PHP value normally
escapes a process:

- `__serialize()` **throws** rather than redacting, because a queued job's
  payload is written to the jobs table in plain text. "Let's do this in the
  background" therefore fails while somebody is writing it.
- `__debugInfo()` and `jsonSerialize()` cover `dd()`, `var_dump()`, a log line
  with the object in its context, and anything that JSON-encodes into a
  response.
- `__toString()` covers interpolation into a message.
- `#[\SensitiveParameter]` keeps them out of stack traces, which is where they
  would otherwise reach an error reporter attached to an unrelated exception.

Premiums are cached on a **hash** of the inputs, never the values: a cache keyed
on plates and ID numbers is a database of plates and ID numbers sitting
somewhere nobody thinks of as a database.

## Notifications are logged, not sent

`PartnerNotifier` is an interface with a logging implementation bound by
default. The marketplace's loop is complete without a real channel — the
response row and its token are written before any notification is attempted, so
an agency can quote from a link whether or not delivery worked — and what is
missing is only the push that tells them to look.

It deliberately reports failure rather than pretending to succeed, so the
fallback path is the one being exercised. Swapping the binding in
`AppServiceProvider` is the whole of the change when Telegram and mail land.

## Guest access, without signed URLs

The old application minted a fresh signed URL for each link a guest was sent.
That works when the pages and the signer are one application; with a separate
frontend the signature would have to cover a URL the API does not own.

`quote_requests.access_token` replaces it: unguessable, scoped to one request,
issued once on the submission response and never returned by any other
endpoint. It is the same guarantee and, unlike a signature, it can be revoked.
Compared with `hash_equals`, and a wrong token gets a 404 rather than a 403 —
telling somebody a request exists but is not theirs is more than they need.

## The travel marketplace has one agency, and it is the fixture

`test-travel-agency` is the only `tourism` organization in the live database,
and its nine destinations are the only ones anyone serves. Its reachability
comes from a staff account, which the import does not copy (personal data), so
in `findex_new` no destination is served at all and every travel request is
correctly refused with `NO_PARTNERS_FOR_DESTINATION`.

That is the right behaviour for the data, and it means the travel flow cannot
be verified against production data — the tests supply their own agencies.
Before travel goes live, real agencies need destinations and a Telegram chat
id or a staff account, and the fixture needs deactivating.

## Data quality noted, not fixed

The old project is read-only, so these are recorded rather than corrected. They
carry over into the new database through the import and should be cleaned up on
the old side, or during a later import pass:

- **`Test Travel Agency` is an active organization in the live database**
  (slug `test-travel-agency`, `is_active = 1`, description "A test agency for
  local development. Not a real business."). It is therefore on the current
  site's `/travel-agencies` page now, and it came across in the import. Nothing
  here touches the old database, so this needs deactivating on the old side -
  it is the only agency listed, so that page currently shows one fake business
  and nothing else.
- `mortgage_offers.interest_rate_min` was `NOT NULL` in the legacy schema, which
  made the ranker's "offer with no rate" branch unreachable — it has always had
  an `incomplete` list for offers that cannot be ranked, and no row could ever
  reach it. The new column is nullable, so an APR-only offer or a
  half-successful scrape is listed as incomplete rather than dropped or
  invented. Of the 14 offers imported, 6 have no APR collected and are ranked
  on the headline rate with a badge saying so.
- `branches.city` contains non-city values — `Regions`, `Gegharquniq`, `Lori`,
  `Shirak`, `Kotayq`, `Syuniq`, `Tavush` are provinces, not cities — plus one
  lowercase `gavar` and one Armenian-script `ք. Վանաձոր` that duplicates a
  Latin-script entry. 47 entries in a filter that should have far fewer.
- No exchange-office organization currently carries a currency rate, so the
  market filter has only one value behind it. That is correct behaviour from
  correct data, but it means the bank/exchange split is untested against
  production data.

## The design system was rebuilt from the old app, not reinvented

The brief said the old project is the visual reference. The first pass ported
its `@theme` tokens and then built generic primitives around them, and nobody
compared a rendered page against the old site until the client did. They did
not match. The gaps were systematic rather than per-page, so the fix was too.

**No fonts were loaded at all.** `main.css` named `"FreeSans"` and
`"Montserrat"` and neither existed in the app - every page rendered in the
system UI face. This was the single largest reason the migrated pages did not
look like Findex, and it was invisible to every test, because a font that does
not load changes no markup.

  - `public/fonts/` now carries FreeSans (the same per-script subsets the old
    application serves, from its `tools/subset-freesans.py`) and, under
    `vendor/`, Montserrat and Allerta Stencil taken from Bunny Fonts and
    self-hosted. The old app self-hosts these too - `laravel-vite-plugin`
    downloads them at build time - so this is the same bytes from the same
    source, just checked in rather than fetched by a build step Nuxt does not
    have.
  - `fonts-freesans.css` and `fonts-fallbacks.css` are copied verbatim. The
    fallbacks are metric-matched faces that render from a font the visitor
    already has, resized and re-baselined to occupy exactly the space the real
    face would; without them the text visibly resizes when the real font lands,
    or never stops being wrong, since FreeSans is `font-display: optional`.
  - Manrope and Caveat are deliberately left out. They belong to the travel
    design pack, which has not been ported to that level of fidelity yet, and
    their fallback faces are stripped from `fonts-fallbacks.css` to match - a
    fallback for a family nothing declares is a face the browser can never use.
  - `useFontPreloads()` emits the preloads per locale. Armenian is 400-weight
    only: the source font has no Armenian bold to subset, and preloading a file
    that does not exist costs a 404 on every page view. That is what the old
    layout's `file_exists()` guard was for.

**The primitives were the wrong shape.** Measured against the old
`resources/css/app.css` and its blade components: the container was 1280px
against 1360px; the button had no lift on hover where the old one rises 2px
into a deepening shadow; the card was a hairline box with `p-5` where the old
one is `rounded-3xl` with a `0 4px 20px rgb(0 0 0 / 0.05)` ambient shadow and
`p-6 sm:p-8`; fields were `px-3 py-2` against `px-4 py-2.5` with a 3px focus
ring. `site-container`, `btn`, `btn-primary`, `btn-secondary`, `btn-ghost`,
`field` and `card-surface` are now ported utilities, and `AppButton`,
`AppCard`, `AppContainer` and eleven pages' ad-hoc field classes delegate to
them, so the next disagreement has one place to be fixed.

**Every page opened on bare white.** The old site opens each main page with a
full-width `bg-primary/5` band, ruled off at the bottom, holding an h1 that
runs to `text-5xl` at desktop. `PageHero` is that component, ported including
its `eyebrow` / `illustration` / `steps` slots, and adopted on exactly the
pages that used `x-page-hero`: rates, banks, a bank category, mortgages,
organizations and auto insurance.

**The header and footer were placeholders.** The footer is now the old
four-column layout with the wordmark, the app-store button, the disclaimer and
the socials; the header is the old five-entry nav with its duotone `NavIcon`
glyphs, the Banking dropdown built from the categories the API reports as
enabled, the flag language switcher, and the full-screen mobile overlay - which
the previous header had no equivalent of at all, so a phone had no navigation.

## The homepage and about page, rebuilt to their real layouts

The homepage was a plain heading over the rates highlight. The old one is six
sections and now so is this one: `HeroCarousel`, `ServicesGrid`, the rates
table, `TrustSection`, `TopRatedOrganizations` and the news strip.

  - The carousel lays every slide out from the first render, stacked in one
    grid cell at opacity 0 for all but the active one. The old version cloaked
    the inactive ones until Alpine booted, which sized the cell to slide 1 and
    then jumped ~190px. Only the first slide's heading is an `h1`; the other
    three are paragraphs, or the site's most-linked page would carry four.
  - Rotation is client-only, pauses on a hidden tab, and does not start at all
    for a visitor who has asked for reduced motion. `HeroCarousel.spec.ts`
    tests both halves of that, so the guard cannot pass vacuously.
  - The trust band's figures are the directory's own total and the currency
    list's length, read from the API. A page claiming to compare forty banks
    while the directory lists twelve is worse than a page with no figure.
  - `GET /v1/organizations?rated=1` was added for the top-rated list. Without
    it "top rated" is the first four rows of an unreviewed directory ordered by
    a null rating. It is `whereHas('reviews')`, not
    `having('reviews_count', '>', 0)`: `reviews_count` is a `withCount()`
    subquery alias rather than a real aggregate, and MySQL's relaxed SQL mode
    is the only reason HAVING against it ever worked - SQLite rejects it.

About is now the old sectioned page - tinted hero with the pillar composition
beside it, then mission, values, stats, how-it-works and a closing band, each
ruled off from the last - rather than the prose page it was. Its stats come
from the same two endpoints as the homepage's.

### Still missing, and known

  - **The header's account and Telegram controls**, which have nothing to link
    to until accounts are migrated. The about page's closing CTA and the rates
    table's alert link are pointed at `/rates` and omitted respectively for the
    same reason.
  - **Ads.** The old homepage and rates page carry an `x-ad-slot` beside the
    main column, backed by an `Ad` model with placements and dismissal. Not
    migrated, and the sections are laid out full-width without it.
  - **`/api`**, the API documentation page. It is left out of the footer's
    Rates column rather than linked to a 404; it depends on API keys and the
    embeddable widgets, both of which are integration work.
  - **Manrope and Caveat**, for when the travel design pack is ported at
    fidelity. Their faces and fallbacks were deliberately left out.

## Customer accounts

Register, sign in, sign out, `me`, confirm an address, resend the link.
Organization and writer accounts still wait on their dashboards.

One Sanctum guard serves both clients. A browser on a stateful origin gets a
session cookie and never sees a credential in JavaScript; anything sending
`device_name` gets a bearer token instead. `/auth/logout` deletes only the
token that was used, so signing out on a phone does not sign out the tablet.

Verification is a sha256 token on the user row, not a Laravel signed URL: the
page that spends it is on the Nuxt origin, which cannot verify our signature.
Issuing a new token invalidates the old one, spending it clears it, and it
expires after 24 hours. Resends are limited to one a minute.

### Two traps

  - **SSR has no Origin header.** `EnsureFrontendRequestsAreStateful` decides
    whether to honour a session cookie by matching Origin or Referer against
    `SANCTUM_STATEFUL_DOMAINS`, and a fetch from the Nuxt server sends neither,
    so every authenticated page rendered logged-out and flipped on hydration.
    `useApi` now sets `Origin` to `siteUrl` on server-side requests. The site's
    host must therefore be in `SANCTUM_STATEFUL_DOMAINS` in every environment.
  - **A test's guards outlive its requests.** Sanctum's guard is a
    `RequestGuard`, which caches its user for the life of the instance, and in
    a test that instance spans requests - so a caller stayed authenticated after
    signing out. `TestCase::forgetGuards()` drops them, as a real request
    boundary does.

Still to come: Google and Apple sign-in (the columns and the unique indexes are
in place), password reset, rate alerts, and the API keys page.
