# Findings & Assumptions Log

Kept live during the build. Each entry: what was found, what I did about it, and whether it's
(a) a data quality problem, (b) a business rule I hadn't understood yet, or (c) a genuine question
for the client.

---

### 1. "Assigned To" on Jobs is not the full staffing picture — the real Job↔Technician relationship is many-to-many

**Found:** The Jobs sheet has a single `Assigned To` column, which reads like one technician per
job. But cross-referencing against Timesheets shows many jobs have hours logged by *multiple*
technicians (e.g. J-3001: Danh Nguyen + Tom Wallace; J-3006: Danh Nguyen + J. Fitzsimmons; J-3013:
Tom Wallace + Priya Raman). In every case, the person named in `Assigned To` is one of the
technicians who logged time on that job — so it's the lead/primary technician, not the exhaustive
list of who worked it.

**Decision:** Model Jobs↔Technicians as many-to-many, with Timesheets as the join table carrying
hours/date/notes. Keep `Assigned To` as a `lead_technician_id` field on the job for quick
reference and default filtering, but treat Timesheets as the source of truth for "who worked on
this job."

**Category:** (b) business rule not obvious from the column headings — this is the relationship
the brief's warning was pointing at.

**Correction after review:** J-3030 (status `Scheduled`) has Tom Wallace in `Assigned To` but
zero Timesheet rows — the job hasn't started, so nobody has logged time yet. This means the lead
technician is *not* always derivable from Timesheets (there may be no timesheet rows at all for a
job that's booked or scheduled). That's a stronger reason to keep `lead_technician_id` as a real,
independently-set column on Job rather than a value computed from Timesheets — it's the only
record of staffing intent before any hours exist.

---

### 2. Client identity doesn't match on name — it matches on phone/email

**Found:** "Harrow Property Care" (J-3001) and "Harrow Property Care Pty Ltd" (J-3008) share the
same phone, email, and site address. Same client, inconsistent name entry (office manager typed
it differently on different days).

**Decision:** Treat phone+email as the canonical client identity during import; pick one
canonical display name (used the more complete/formal one, "Harrow Property Care Pty Ltd") and
merge job history under a single client record.

**Category:** (a) data quality problem.

---

### 3. Clients genuinely operate multiple sites — this is a real structure, not an error

**Found:** Every established client except one has jobs logged against two clearly distinct
addresses (different street, often different suburb) under the same phone/email — e.g. Aldridge
Aged Care at both 102 Waratah Ave, Nedlands and 7 Fernhill Cres, Como; Novara Health at Midland
and Cannington; Coast Cafe Group at Cottesloe and Fremantle. This is consistent across 6 of 8
clients, so it reads as normal for this business (a facilities/aged-care/retail client with
several properties), not a data error.

**Decision:** Model Sites as their own table, belonging to a Client, with Jobs pointing at a
Site (which in turn implies the client). This also gives "open a client and see their job
history" a sensible middle layer instead of duplicating address text on every job row.

**Category:** (b) business rule — the data model needs a Sites entity that the sheet headers
don't suggest on their own.

---

### 4. One address variant looks like a typo, not a genuine second site

**Found:** Marlow Group's other 5 jobs all list "310 Hay St, Perth". J-3028 alone lists "318 Hay
St, Perth" — same suburb, one digit off, same phone/email. Unlike the genuine multi-site clients
above (different street/suburb entirely), this looks like a fat-fingered entry rather than a real
second site.

**Decision:** Treat it as the same site as the other 5 Marlow Group jobs (310 Hay St) for import
purposes, and note the discrepancy rather than silently creating a second site for one job. The
original "318 Hay St" string is preserved on the job record's import notes (not silently
overwritten) so the correction is visible and reversible if the client tells us it's a real
second tenancy — at that point it's a one-line fix to split it into its own Site.

**Category:** (c) I'd confirm this one with the client — it's a plausible typo but I can't be
certain there isn't a second Marlow Group tenancy at 318 Hay St.

---

### 5. Job status values are free text, not a controlled list

**Found:** `Status` contains `Complete`, `completed`, `DONE`, `In Progress`, `Open`, `Scheduled` —
same states, inconsistent casing/wording depending on who typed it.

**Decision:** Normalise to a fixed enum on import: `open`, `scheduled`, `in_progress`,
`complete`. Validation on the Filament form restricts future entries to these values.

**Category:** (a) data quality problem.

---

### 6. Dates are in at least three different formats

**Found:** `Date Booked`/`Date Completed` mix `DD/MM/YYYY` (e.g. 06/01/2025), ISO `YYYY-MM-DD`
(e.g. 2025-01-22), and a written form (e.g. "20 Jan 25").

**Decision:** Parse defensively on import (try DD/MM/YYYY first, since that's the Australian
convention and the dominant format; fall back to ISO and the written form) and store as proper
dates. Went with DD/MM as the default over MM/DD because the business is Perth-based and the
majority of unambiguous rows (day > 12) are only consistent under DD/MM.

**Category:** (a) data quality problem.

---

### 7. Technician names in Timesheets are abbreviated and inconsistent

**Found:** Timesheets mostly use `D. Nguyen`, `T. Wallace`, `S. O'Brien`, `P. Raman`, but one row
(J-3008) uses the full `Danh Nguyen` instead. Jobs and Technicians both use full names throughout.

**Decision:** Normalise on import by matching surname + first initial against the Technicians
sheet's full names.

**Category:** (a) data quality problem.

---

### 8. A timesheet technician doesn't exist in the Technicians sheet at all

**Found:** `J. Fitzsimmons` logs hours on three jobs (J-3006, J-3010, J-3018) but never appears in
the Technicians sheet (which only lists Danh Nguyen, Sam O'Brien, Tom Wallace, Priya Raman, Ben
Cartwright).

**Decision:** Import as a technician record with charge/cost rate left blank, flagged, so the
hours aren't silently dropped — but I'm not guessing at a rate for someone the client didn't
give us rates for.

**Category:** (c) genuine question for the client — is Fitzsimmons a subcontractor billed
differently, an employee missing from the owner's staff list, or a data entry error for one of
the other four names? This materially affects the labour-cost feature in Task 2, since we have no
cost rate for him.

---

### 9. A timesheet row references a job that doesn't exist in this workbook

**Found:** `S. O'Brien` has a timesheet entry against `J-2988` ("Carried over from December job
book"), but Jobs only covers J-3001–J-3030. J-2988 predates this extract.

**Decision:** Exclude this row from the import — there's no job record to attach it to, and
fabricating one would misrepresent data we don't have. Documented here instead of silently
dropped.

**Category:** (a)/(c) mixed — it's a data quality gap in *this extract* (missing prior-period
job book), but whether historical data before this extract needs to be brought in at all is a
question for the client, not something to guess at.

---

### 10. A self-correcting negative-hours entry

**Found:** The last Timesheets row is `P. Raman, J-3022, 20/03/2025, -6.5, "Entered wrong way
round, needs fixing"` — paired with an earlier correct entry of `P. Raman, J-3022, 20/03/2025,
6.5, "Assisting"`. The negative row nets the positive one to zero.

**Decision (revised):** Import both rows as-is rather than excluding them. Job↔technician
attribution is derived from Timesheets (finding 1) — dropping both rows would remove Priya Raman
from J-3022 entirely and lose the "Assisting" note along with it, which is worse than showing a
net-zero total. They're left to net to zero in any hours total, which is honest: "entered wrong
way round, needs fixing" tells us the *sign* was wrong, not what the correct hours figure should
have been, so 0 and 6.5 are both guesses — the data doesn't let us pick between them. Going
forward, new timesheet entries are validated to be `> 0` in the Filament form so this can't
recur; it only exists in imported history because that's what's genuinely in the sheet.

**Category:** (a)/(c) — the negative entry itself is a data quality problem (self-flagged by
whoever entered it), but the true hours figure for that line is a genuine unknown, not something
safe to infer — worth confirming with Priya Raman/the office directly if it matters for payroll.

---

### 11. Ben Cartwright (inactive) confirms the staff list retains people who've left — strengthens the read on Fitzsimmons

**Found:** Ben Cartwright is `Active = N` in Technicians, has no jobs and no timesheet rows
anywhere in the extract. He's kept on the list despite being fully inactive — the owner doesn't
delete people, just flags them inactive.

**Decision:** Because the staff list is retention-not-deletion, an employee who left would still
show up here (inactive, with historical jobs/hours attached). J. Fitzsimmons doesn't appear at
all, active or inactive — which is more evidence he was never on this staff list in the first
place (a subcontractor or omission), rather than a former employee who was fully deleted. Doesn't
change the decision in finding 8, but it's the reasoning that supports it. Also drives two build
decisions: (i) validation — inactive technicians can't be assigned to new jobs (Ben Cartwright
shouldn't appear in the "assign technician" picker for new work), and (ii) the technician list
view needs a sensible empty state for "no jobs yet" (Ben has never worked one in this data).

**Category:** (b) business rule inferred from the data's own conventions.

---

### 12. `Date Completed` is populated if and only if `Status` is a "complete" variant — a validation rule, not a coincidence

**Found:** Checked all 30 rows: every job with `Status` of `Complete`/`completed`/`DONE` has a
non-null `Date Completed`, and every job with `Open`/`Scheduled`/`In Progress` has a null
`Date Completed` — no exceptions. J-3029 (Open) additionally has no assigned technician and no
amount, consistent with "not yet quoted or staffed."

**Decision:** Treat this as an inferred validation rule rather than a coincidence to preserve
by accident: the Filament form should require `date_completed` when status is set to Complete,
and disallow setting it otherwise (or clear it automatically if status is changed back). Written
up before building the forms so validation reflects the rule the data already demonstrates, not
something bolted on after the fact.

**Category:** (b) business rule inferred from the data.

---

### 13. Whether Job carries a denormalised `client_id` alongside `site_id`

**Found/considered:** Job → Site → Client is the normalised path (finding 3), so `client_id` is
always reachable via `job.site.client_id`. The question is whether to also store `client_id`
directly on the Job row.

**Decision:** No denormalised `client_id` on Job. It would have to be kept in sync with
`site_id` any time a job's site changes (another place for the two to drift out of sync, which is
exactly the kind of inconsistency this whole exercise is about cleaning up), and at this data
volume (30 jobs) the extra join to get from a job to its client costs nothing worth optimising
for. If reporting queries against a much larger dataset later show the join is actually a
bottleneck, add it then with a documented reason — not speculatively now.

**Category:** (b) — a modelling decision, not a data issue, recorded here since it's structural
and I want to be able to explain it as my own call.

---

*(Further findings from Task 2/3 will be appended below as they come up.)*
