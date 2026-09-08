# findex-back — Findex API

The Laravel REST API behind Findex. It owns the database, the domain rules, the
scrapers and the queues. It renders no public HTML: every page a visitor sees is
served by [`findex-front`](../findex-front).

This is the **new** application. The live Laravel/Blade site is
[`findex-back`](../findex-back) and is read-only reference material — see
`docs/MIGRATION.md`.

## Running it

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate
php artisan serve          # http://localhost:8000
```

The API is at `http://localhost:8000/api/v1`. Hit that root for an index of what
is available.

## Getting real data in

The old application's database is readable over a second, **read-only**
connection. Nothing in this codebase writes to it.

```bash
php artisan import:legacy-rates
```

Idempotent — every write is an upsert keyed on the same public identifier the
new schema uses, so it can be re-run after a schema change or a fresh scrape.

## Layout

```
app/
  Domain/          business rules — no HTTP, no framework glue
    Rates/
      Services/    RateQuery, MarketRateService
      Data/        RateIntent, RateSort
  Http/
    Controllers/Api/V1/   thin — parse input, call a service, return a Resource
    Resources/Api/V1/     the public contract
  Models/
routes/
  api/v1/          one file per domain
  web.php          almost empty, on purpose
```

## Conventions

Every response has the same shape:

```
Collection    { "data": [...], "meta": {...} }
Single        { "data": {...} }
Validation    422  { "message": "...", "errors": { "field": ["..."] } }
Domain error  4xx  { "message": "...", "code": "MACHINE_READABLE" }
```

Clients branch on `code`, never on `message` — the message is prose and may be
translated.

Rates are **strings** at a fixed scale of 4. They are exact decimals; parsing one
into a float is how `366.99999` reaches a user.

The API is **not locale-aware**. Where a value is genuinely prose it returns
every translation and the client picks, so one cached response serves all three
locales and the mobile app alike.

## Tests

```bash
php artisan test
```
