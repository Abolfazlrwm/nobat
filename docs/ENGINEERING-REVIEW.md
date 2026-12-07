# Booking integrity review

**Scope:** review branch based on `main` at `6bdce16`. This is a tested engineering milestone, not a production certification. [Pull request and hosted checks](https://github.com/Abolfazlrwm/nobat/pull/33).

## System and decisions

Nobat is a Persian-first, multi-business appointment system. The public Vue/Inertia wizard reads slots from Laravel and submits reservations to the booking service. That service rechecks the staff grid inside a transaction. Customers can track bookings, reschedule and download paid invoices. The authenticated dashboard and token API scope management data to their users. Payments, SMS and webhooks cross external service boundaries. Scheduler and queue processes handle work outside the request cycle. SQLite is used for development and the demo; the Compose stack targets MySQL and Redis.

The priority was to protect existing data and restore advertised workflows, not to change the public API or replace the UI. No schema migration is needed. All times, staff IDs and invoice signatures keep their existing formats.

## Findings and changes

| Surface | Previous behavior | Regression protection |
| --- | --- | --- |
| Availability | Unassigned staff lookup mixed every schedule into one grid and attributed each time to all free staff. It repeated overlapping starts. Tomorrow's grid did not apply the lead-time cutoff. | Public slots endpoint checked against default, custom, inactive and occupied staff; separate clock-frozen midnight case. |
| Customer ledger | Projecting the invoice without its appointment foreign key prevented Eloquent from attaching it. The history split repeatedly searched the upcoming list and requeried series membership. | Paid invoice link verified against Laravel's signature validation. Existing tests cover history order, ownership and recurrence. The new split is one partition and series membership comes from the same account-scoped result. |
| Seeding | The normal production seed installed shared demo logins as well as roles. | A production-mode test checks the role and the absence of users and businesses. Local development and explicitly enabled demo installations retain their setup. |
| Backups | A backup could commit unrelated changes. Its test helper removed files from the real backup directory. A non-throwing remote write failure could be treated as success. | Backup suite uses a fake local disk and real SQLite snapshots. A transaction test checks that the caller can still roll back and no snapshot is produced. |
| Browser testing | Setup edited the working environment, reset whichever database was configured and could attach to a server it did not own. | The launcher migrates a newly allocated SQLite file, seeds it, uses private logs/storage and cleans it up. All seven browser specs ran against this launcher. |
| Dependencies | Production npm audit reported five affected entries in the localization stack; the full audit also reported a critical issue in a development dependency. | Targeted patch versions, not a blanket upgrade: Vue I18n 11.4.26 and cross-spawn 7.1.2. Production audit clean; five moderate dev-tooling entries remain. |

## Second review pass

| Surface | Previous behavior | Regression protection |
| --- | --- | --- |
| Webhook destinations (SSRF) | Any `url` was accepted. A manager could target cloud metadata, loopback or private services and read status codes and error text back from the delivery log; redirects were followed. | `OutboundUrlGuard` vets scheme, credentials and every resolved address against IANA special-purpose ranges at registration and before each attempt, pins the vetted IP in cURL and refuses redirects. Eight registration scenarios, a DNS-rebinding delivery test and unit tests for the range classifier. |
| Payment settlement | The verify lock (10 s) was shorter than the gateway budget (~30 s). A repeat callback could confirm while the first verify was still running; the first caller then took the expired-hold branch and **refunded a valid payment**. | Settlement is a compare-and-set `UPDATE`; a reentrant gateway test replays the overlap and asserts one confirmation, one webhook and no refund. Old code returned `expired_refunded`. |
| Manager cancellation of paid bookings | Status changed first and the refund result was ignored. | Refund runs first; a failing gateway keeps booking and payment intact and shows an error. |
| Payment start | A gateway outage produced a 500 page. | Redirect to the tracking page with a retry message; hold untouched. |
| Discount caps | Limits were checked before the row lock was taken, so concurrent bookings could exceed them despite the documented guarantee. | Re-checked under `lockForUpdate`; the race test shows the old code redeemed a one-use code twice. |
| CSV export | Guest-supplied names starting with `=`/`+`/`-`/`@` became live spreadsheet formulas. | Cells are neutralised; feature and unit tests. XLSX already used inline strings. |
| Reminders | Hourly passes could queue the same reminder twice when the queue lagged. | `ShouldBeUnique` per appointment; two scheduler passes push one job. |
| Token login | Unknown e-mails skipped the hash check (timing oracle). | One hash check always runs; asserted with a counting hasher. |
| CI | Labeler and Greetings failed at startup (GitHub's `pull_request_target` block). | Moved to non-privileged triggers; CodeQL added for TypeScript and workflows. |

Each new regression test was executed against the previous implementation and failed there before passing with the fix.

## Verification on Windows

- PHP 8.5 / SQLite (second pass): **416 tests, 2,755 assertions**; first pass: 354 tests. Before the booking and invoice fixes, all three new customer-facing regressions failed.
- JavaScript: **27 Vitest tests**. **Seven Playwright specs** passed using installed Chrome; the browser CDN returned HTTP 403 for the managed Chromium download.
- `composer validate --strict`, Composer audit, PHPStan/Larastan (repository baseline), Pint, ESLint, Prettier and vue-tsc passed. Five obsolete static-analysis suppressions were removed. No local coverage driver was installed; local test counts are not a coverage percentage.
- Vite production build passed with all 88 manifest entries resolved. The entry chunk fell from 568.47 kB to 386.25 kB (gzip 191.08 → 133.11 kB), below Vite's 500 kB warning threshold. No production latency or throughput benchmark was run.
- Current tree checked for common high-confidence credential patterns; historical filenames checked for common private-key and environment files. No matches in those checks. This is not an exhaustive history secret scan.

## Release gates and follow-up

1. Review hosted Linux CI and its coverage gate. Validate an actual production-image build with MySQL and Redis, including simultaneous reservations for the same staff member. The local Docker engine was not running. SQLite tests do not prove MySQL lock behavior.
2. On any previously seeded non-demo deployment, have the operator review and disable or rotate demo accounts as appropriate. This branch does not delete existing accounts. Verify environment/secret injection, trusted proxy boundaries, and exclusion of local runtime data from the container build context before deploying.
3. Exercise payment, refund, SMS and off-site restore workflows with staging credentials and durable storage. No live gateways or production infrastructure were touched.
4. Resolve the remaining development-only npm advisory chain after compatibility testing. Measure customer-history payload size and bundle loading before introducing pagination or more code splitting.

No release tag, deployment, or production data change is part of this milestone.
