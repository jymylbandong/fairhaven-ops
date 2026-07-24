# Data Model — Task 1

## Source sheets vs. real entities

The workbook has three sheets (Jobs, Timesheets, Technicians) but the real model has **five
entities**, because two relationships hide inside the sheets that the column headers don't
surface:

1. A **Client** can have more than one **Site** (address). The Jobs sheet flattens client and
   site into the same row, which makes every client look single-site until you cross-reference —
   see [finding 3](./findings.md#3-clients-genuinely-operate-multiple-sites--this-is-a-real-structure-not-an-error).
2. A **Job** can have more than one **Technician** working it. `Assigned To` reads as one tech per
   job; Timesheets shows it's really the lead technician, and the job↔technician relationship is
   many-to-many — see [finding 1](./findings.md#1-assigned-to-on-jobs-is-not-the-full-staffing-picture--the-real-jobtechnician-relationship-is-many-to-many).

## Entities

```
Client
 ├─ id, name, phone, email
 └─ has many Sites

Site
 ├─ id, client_id, address, suburb
 └─ has many Jobs

Technician
 ├─ id, name, role, charge_rate, cost_rate, start_date, licence_no, active
 └─ has many Timesheets (through jobs, many-to-many with Job)

Job
 ├─ id, job_no (unique, e.g. J-3001), site_id, lead_technician_id (nullable), job_type,
 │  description, status (enum), date_booked, date_completed (nullable), amount_ex_gst (nullable)
 │  — no client_id: reachable via site.client_id, see "Why no client_id on Job?" below
 └─ has many Timesheets; belongsToMany Technician through Timesheets

Timesheet
 ├─ id, job_id, technician_id, date, hours, notes
 └─ join table between Job and Technician, but kept as a first-class entity (not a
    pivot-only table) because it carries its own attributes (date, hours, notes) that
    matter on their own — e.g. "total hours per technician," "hours logged this week."
```

## Relationships

- **Client 1—N Site** — a client's contact details (name/phone/email) stay constant; the site
  (address/suburb) varies. Identity for dedup purposes is phone+email, not the name string
  (finding 2).
- **Site 1—N Job** — every job happens at one site. Client is reachable through the site, so
  "open a client → see job history" is `client → sites → jobs`.
- **Job N—M Technician via Timesheet** — a job can be worked by several technicians on
  different days for different hours. `Job.lead_technician_id` is kept as a direct FK, not
  derived from Timesheets — J-3030 is `Scheduled` with a lead technician assigned but zero
  timesheet rows (work hasn't started), so the lead can't always be computed from timesheet data.
  It's independent staffing intent, and Timesheets is still the record of who actually worked the
  job once hours exist.
- **Technician 1—N Timesheet** — used for "open a technician → see their work and total hours."

## Why not simpler?

- **Why not just three tables matching the three sheets?** Because `Client` isn't reliably
  identifiable from the Jobs sheet alone (name varies), and because collapsing Site into Client
  would either lose multi-site clients or force duplicate client rows per address — both wrong.
  A flat `jobs` table with `client_name`/`address` text columns would work for display but
  couldn't answer "show me this client's other sites" or catch the Harrow Property Care name
  mismatch.
- **Why a separate Site table instead of address columns on Job?** Because the same
  address/suburb pair recurs across many jobs for the same client — normalising avoids
  re-typing/re-drifting the address on every job and gives a natural place to hang "which sites
  does this client have" later, which several clients clearly need.
- **Why not merge Timesheet into a pivot with no id/notes?** Because the brief needs "how many
  hours each person put in" per job and technician, and the notes/date on each entry are real
  data the office wants to keep (e.g. "Entered wrong way round" — finding 10), not disposable
  pivot metadata.
- **Why no `client_id` on Job?** Job → Site → Client is always reachable through the FK chain, so
  a denormalised `client_id` on Job would only exist to save a join, at the cost of a second
  place it can drift out of sync with `site_id` if a job's site is ever corrected. At 30 jobs
  that join costs nothing worth optimising for — see [finding 13](./findings.md#13-whether-job-carries-a-denormalised-client_id-alongside-site_id).

## Inferred validation rules (from data, not the brief)

Two rules the data itself demonstrates with no exceptions, applied to the Filament forms rather
than only to the import (finding 12, finding 11):

- `date_completed` is set if and only if `status` is Complete — required when marking a job
  complete, disallowed (or auto-cleared) otherwise.
- Inactive technicians (`active = false`, e.g. Ben Cartwright) are excluded from the "assign to
  job" picker for new work — the sheet never assigns inactive staff to anything.
- New timesheet entries must have `hours > 0` — the one negative row in the sheet is
  self-flagged as an error (finding 10), not a pattern to allow going forward.

## Open items before schema (flagged in findings, not blocking)

- Whether `J. Fitzsimmons` is a technician we should insert with blank rates (finding 8).
- Whether the Marlow Group `318 Hay St` row is a genuine second site or a typo — importing as the
  same site as the other 5 jobs, original string preserved in an import note (finding 4).

I'll proceed with the documented default assumptions from the findings log unless you say
otherwise — flagging here because they affect whether the `technicians` and `sites` tables get 5
vs 6 rows and 8 vs 9 rows respectively when seeded.
