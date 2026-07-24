# Fairhaven Mechanical Services — Job Management System

A Laravel + Filament replacement for the three spreadsheets (job book, timesheets, staff list)
Fairhaven currently runs on.

## Stack

- **PHP 8.2**, **Laravel 12**, **Filament 3.3** (admin panel)
- **SQLite** for the database — zero setup, and there's no workload here that needs more.
  See [docs/data-model.md](docs/data-model.md) for the schema and reasoning, and
  [docs/findings.md](docs/findings.md) for every data-cleaning decision made on import.
- **phpoffice/phpspreadsheet** to read the source workbook during import.

## Setup

Requires PHP 8.2+ and Composer. No database server, no Node/npm — Filament ships its own
compiled assets, so there's no frontend build step.

```bash
composer setup
```

This does everything needed to get a working app from a clean checkout: installs
dependencies, creates `.env`, generates the app key, and runs
`migrate:fresh --seed`, which creates the schema and imports the real workbook data via
[`App\Console\Commands\ImportWorkbook`](app/Console/Commands/ImportWorkbook.php) (the
workbook itself is bundled at `database/data/fairhaven.xlsx`, so this
works from a fresh clone with no external files needed).

If you'd rather run the steps individually:

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
```

Then start the app:

```bash
php artisan serve
```

Visit `http://localhost:8000` — it redirects straight to the panel at `/admin`.

**Login:** `office@fairhaven.test` / `password` (seeded by `DatabaseSeeder`). This is the
one login for "the office" — see [docs/notes.md](docs/notes.md) for why there's no
role/permission system.

## Re-running the import on its own

```bash
php artisan import:workbook
```

Refuses to run against a database that already has data (`Client`/`Technician`/`Job` rows) —
run `php artisan migrate:fresh` first if you want to re-import from scratch. Accepts an
optional path argument to import a different workbook:

```bash
php artisan import:workbook /path/to/another-export.xlsx
```

## Tests

```bash
php artisan test
```

Not exhaustive (out of scope per the brief) — covers the import producing the right record
counts, every panel page rendering for a logged-in user, and the two inferred validation
rules (status ↔ date_completed, hours > 0) actually working through the Filament forms, not
just existing in code.

## Project docs

- [docs/data-model.md](docs/data-model.md) — the real entities/relationships behind the
  three sheets, and why.
- [docs/findings.md](docs/findings.md) — every data quality issue, business rule, and
  open question found in the workbook, with what was done about each.
- [docs/notes.md](docs/notes.md) — what was built, what was left out, what's next, and
  roughly how long each phase took.
