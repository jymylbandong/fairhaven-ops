# Notes

## What was built

All five brief requirements for the office:

- **Job detail page** with client, site, lead technician, hours-by-technician (grouped,
  summed), and status/dates/amount in one place.
- **Client page** with their sites and full job history.
- **Technician page** with their work history and total hours.
- **Create/edit** on Jobs, Clients, Technicians, and Sites (via the Client), with validation
  inferred from the data, not guessed: status↔date_completed, inactive technicians excluded
  from assignment, hours must be positive on new entries.
- **Outstanding jobs** as the default tab on the Job Book, with a nav badge showing the count.

Plus the optional Task 2 feature: each job's detail page shows labour cost (hours × each
technician's cost rate) against the quoted amount, with the margin between them — falls back
to "not available" rather than a wrong number when a technician on the job (J. Fitzsimmons)
has no cost rate on file.

The data model is five entities from three sheets (Client, Site, Technician, Job,
Timesheet) — see [data-model.md](data-model.md) for the reasoning. The import command
(`php artisan import:workbook`) implements every decision in [findings.md](findings.md)
directly, so the two documents describe the same logic rather than diverging over time.

Empty states are context-aware rather than a generic "No records" everywhere: an unstarted
job's Timesheets panel explains *why* there's nothing there yet (different wording for
Open vs. Scheduled), an inactive technician's work history reads differently from an active
one with no hours yet, and the Outstanding tab says "Nothing outstanding" rather than
looking broken when every job is done. Two of these are exercised by real records in the
data (J-3029 has no timesheets; Ben Cartwright is inactive with no history), so the tests
for them aren't synthetic.

## What was left out

- **Sites as a top-level nav item.** Managed only through the Client they belong to
  (relation manager) — a site with no client is meaningless here, so a standalone list
  would just be a worse way to find the same records.
- **Role/permission tiers.** One login class ("the office"); every model has a policy that
  just returns `true`. The brief describes one user type doing this work, so building a
  permissions system would be solving a problem nobody has.
- **Editing timesheet entries from the technician's page.** Deliberately read-only there
  (linked back to the job) — editing an hours entry needs the job context (which job, which
  date) more than the technician context.
- **Deeper fuzzy-matching for names/addresses.** The importer handles the specific
  inconsistencies actually present in this workbook (documented in findings.md) rather than
  a general-purpose reconciliation engine — the latter would be solving a much bigger,
  unscoped problem for a one-off import of 30 jobs.

## What would come next

- Confirm the two open questions in findings.md with the client: who J. Fitzsimmons is
  (subcontractor vs. missing staff record), and whether Marlow Group's "318 Hay St" is a
  typo or a real second site.
- If the answer to Fitzsimmons is "subcontractor," the technician form probably needs a
  type field (employee vs. subcontractor) so the missing cost rate reads as expected rather
  than as a data gap.
- GST handling: `amount_ex_gst` is stored and labelled as ex-GST throughout (matching the
  workbook), but nothing calculates GST-inclusive figures — worth checking whether the
  office actually needs that on the job page.
- A "value vs. labour" report across jobs (not just per-job), once there's enough data
  volume for it to be more than a curiosity.

## Timing (approximate, AI-assisted throughout)

- Task 1 — reading the brief/workbook, working out the entity model, writing findings:
  ~25 min, plus a review/amendment cycle with the client (~10 min).
- Task 2 — Laravel/Filament scaffold, migrations, models, import command: ~45 min.
- Task 2 — Filament resources (Job/Client/Technician), relation managers, infolists,
  validation: ~40 min.
- Debugging/testing — two real bugs caught by tests rather than a browser walkthrough
  (Filament's panel access defaults to environment-gated unless `FilamentUser` is
  implemented; `disabled()` form fields aren't dehydrated by default, which silently broke
  clearing `date_completed`): ~20 min.
- Docs and cleanup (this file, README, removing the unused Vite/npm scaffolding): ~15 min.

**Total: ~2.5 hours.** No browser was available in this environment to click through the
panel visually — verification relied on Laravel's HTTP test client driving the actual
Filament/Livewire components (including real form submissions, not just page loads). Worth
a manual click-through before this goes to the client.
