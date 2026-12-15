<div align="center">

# Nobat — نوبت 🗓️

**Multi-business online appointment booking, built with Laravel 12 & Vue 3**

Persian-first, fully RTL, Jalali calendar — booking without phone calls and waiting on hold

[![CI](https://github.com/Abolfazlrwm/nobat/actions/workflows/ci.yml/badge.svg)](https://github.com/Abolfazlrwm/nobat/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Abolfazlrwm/nobat?sort=semver&label=release)](https://github.com/Abolfazlrwm/nobat/releases)
[![Laravel](https://img.shields.io/badge/Laravel-12-red)](https://laravel.com)
[![Vue](https://img.shields.io/badge/Vue-3-brightgreen)](https://vuejs.org)
[![Deploy to Render](https://img.shields.io/badge/deploy-Render-46E3B7?logo=render)](https://render.com/deploy?repo=https://github.com/Abolfazlrwm/nobat)
[![Coverage](https://img.shields.io/badge/coverage-%E2%89%A5%2085%25%20enforced-brightgreen)](https://github.com/Abolfazlrwm/nobat/actions/workflows/ci.yml)

</div>

<p align="center"><sub>🌍 English — <a href="README.md">نسخه‌ی فارسی</a></sub></p>

---

## 🔴 Live demo

**No waiting for the demo:** [choose a service](docs/screenshots/booking-wizard.png)
→ [find a time](docs/screenshots/calendar.png) → [check the booking](docs/screenshots/payment.png).
These are screenshots, so the walkthrough works even while Render starts.

**Can two visitors book the same time?** The [booking test](tests/Feature/BookingTest.php)
checks an already occupied slot. The separate [parallel-process check](scripts/concurrency-check.php)
exercises competing reservations under MySQL in [CI](.github/workflows/ci.yml).

**Try it live:** [nobat-demo.onrender.com](https://nobat-demo.onrender.com) 🚀

The repo ships with a Render Blueprint — hit the button above (or `New + → Blueprint` in the Render dashboard) and you get a live instance with SQLite and seeded demo data in minutes.

Demo accounts (password for all: `password`):

| Role | Email |
|---|---|
| System administrator | `admin@nobat.ir` |
| Business manager (Pars Clinic) | `manager@nobat.ir` |
| Staff member | `staff@nobat.ir` |
| Business manager (Aftab Salon) | `salon@nobat.ir` |

> ℹ️ Render's free plan sleeps the service after 15 minutes of inactivity — the first request after that takes about a minute, and the demo database is rebuilt on every boot.
>
> 🎯 On the demo login page every account has a one-click **Sign in** button — no typing required.

---

## Product tour

The gallery prioritizes real product screens already present in the repository. It focuses on the main customer journey and the operational tools rather than decorative concept mockups.

| Customer experience | Business workspace |
|:---:|:---:|
| **Public landing and business directory** | **Business dashboard** |
| ![Nobat home](docs/screenshots/home.png) | ![Business dashboard](docs/screenshots/dashboard.png) |
| **Jalali booking flow** | **Availability calendar** |
| ![Booking wizard](docs/screenshots/booking-wizard.png) | ![Calendar](docs/screenshots/calendar.png) |
| **Booking confirmation and payment** | **Business analytics** |
| ![Booking confirmation](docs/screenshots/payment.png) | ![Analytics dashboard](docs/screenshots/analytics.png) |

<details>
<summary>Explore more screens</summary>

| Area | Screenshot |
|:---|:---:|
| Sales reports | ![Sales reports](docs/screenshots/reports.png) |
| Customer management | ![Customers](docs/screenshots/customers.png) |
| Waitlist | ![Waitlist](docs/screenshots/waitlist.png) |
| Discount management | ![Discounts](docs/screenshots/discounts.png) |
| Review moderation | ![Review moderation](docs/screenshots/reviews-moderation.png) |
| Business gallery | ![Gallery](docs/screenshots/gallery.png) |
| English dashboard | ![English dashboard](docs/screenshots/dashboard-en.png) |
| Reception booking QR | ![Booking QR](docs/screenshots/qr.png) |

</details>

---

## ✨ Features

### Customer side (no sign-up required)
- 🏢 Cached business directory
- 🧙 **4-step booking wizard**: pick a service → pick a staff member (or "anyone") → pick a day on a **Jalali calendar** → pick a free slot → leave contact info
- 🕐 Real-time slot availability combining working hours, service duration, lead time and existing bookings
- 🎫 Confirmation page with a unique tracking code (ULID)
- 💳 **Online payment (ZarinPal gateway)**: for payment-required businesses the slot stays locked until the payment deadline; printable invoice and SMS/email confirmation
- ⭐ **Ratings & reviews**: after a completed booking, the customer rates the business with stars from the tracking page; the average shows on directory cards and approved reviews on the business page
- 📆 **iCal export**: add the booking to any calendar app (Google Calendar, iOS Calendar…) with one click from the confirmation page
- 📱 **Mobile numbers**: booking and waitlist accept Persian, Arabic and Latin digits, with or without the `+98` country code. Changing the customer or service prompts a fresh discount check.
- 🎟️ **Discount codes**: customers enter a code in the last wizard step and it is validated live; the invoice and payment are charged with the discount applied
- ⏳ **Waitlist**: a fully booked day opens an inline waitlist form right where the empty slot grid is, so customers queue for the first freed slot
- 📱 **Installable PWA**: the web app installs on phones with a Persian/RTL manifest and custom icons
- 🌍 **Trilingual (FA/EN/AR)**: the switcher in the navbar and panel header flips the whole experience — landing, booking wizard, confirmation, auth pages and the full dashboard — into polished English (Inter, Latin digits) and right-to-left Arabic (Gregorian dates with Arabic month names, Latin digits, "Toman" prices); the choice persists in a one-year cookie
- 🛡️ Rate limiting on booking submission (10/min) and slot queries (60/min)

### Business & admin side
- 📊 Statistics dashboard: today's appointments, pending confirmations, next week, monthly revenue + a 7-day chart
- 📅 Appointment management with status/date/staff filters and a guarded status flow (pending → confirmed → done / cancelled / no-show) — final states are immutable
- 💼 CRUD for services (duration & price), staff members and working hours (morning/evening shifts)
- 🗣️ **Review moderation**: approve/delete customer reviews with average-rating stats — only approved reviews go public
- 🎟️ **Discount code management**: percent or fixed codes with a minimum purchase, total and per-customer usage caps, an activation window and one-click enable/disable
- ⏳ **Waitlist board**: per-day queue with statuses (waiting / notified / booked), a "customer reached" action and an automatic hint when a booking is cancelled
- 📈 **Sales reports**: custom date ranges with revenue, status breakdown, top services, a daily trend chart and **CSV export**
- 📑 **Excel export (v1.11.0)**: a real .xlsx file from the same report route — built by Nobat's own OOXML writer with **zero new dependencies** (a stored ZIP with per-part crc32, a right-to-left sheet and a bold header row); the «خروجی اکسل» button sits next to CSV on the reports page
- 📊 **Analytics dashboard (v1.8.0)**: KPI cards for revenue, bookings, completion/cancellation rate, average ticket, unique customers and rating — each compared against the previous period; daily booking & revenue trends over 7/30/90-day ranges, peak hours, a weekday×hour demand heatmap and top services by revenue — with **discount-aware** revenue
- 🖼️ **Photo gallery (v1.14.0)**: every business keeps up to 12 photos with captions and a single cover; managers upload multiple files at once from the new Gallery page (caption editing, cover switching, delete) and the public booking page shows a responsive grid with a lightbox; 10 demo photos (5 per demo business) are seeded at boot
- 🌐 **Bilingual panels (v1.14.0)**: all 14 dashboard pages, the 3 settings pages, the sidebar navigation and every server-side message (flash, validation errors and even the CSV/Excel export headers) now follow the language switcher inside the panel header — Persian keeps the Jalali calendar and Persian digits, English switches to Gregorian dates with Latin digits
- 👥 **Roles**: `super-admin` (manages every business), `manager` (own business), `staff` (own schedule), `customer`
- 🔌 **Public API (v1.10.0)**: a token-based REST API under `/api/v1` — exchange email/password for a Bearer token (only its SHA-256 is stored), then read `me`, `businesses` and paginated, filterable `appointments` under the same tenancy rules as the dashboard; manage tokens from the «کلیدهای API» dashboard page and read the full reference in [`docs/API.md`](docs/API.md)
- 🪝 **Outgoing webhooks (v1.39.0)**: each business registers its own URL and receives 4 events (`appointment.created`, `appointment.status_changed`, `appointment.rescheduled`, `payment.confirmed`) as POSTs signed with **HMAC-SHA256** (Stripe-style `X-Nobat-Signature` header); every delivery keeps its attempt history, response code and error, retries up to **5 times with backoff** on failure and can be redelivered by hand from the Webhooks dashboard page — signature verification guide in [`docs/API.md`](docs/API.md)

### Infrastructure
- 🔐 **Double-booking prevention** with a transaction + `lockForUpdate` on the staff row
- 📨 Queued notifications (database + SMS behind a driver architecture — log driver and a real **Kavenegar** gateway driver included)
- ⏰ **SMS reminders (v1.9.0)**: the hourly `nobat:send-reminders` command covers every confirmed appointment in the next 24 hours; "send first, stamp after" — a gateway failure is retried, a success is never repeated; switch off with `NOBAT_SMS_REMINDERS=false`
- 🧪 **Pest, Vitest and Playwright coverage**: slot logic, conflict prevention, authorization, status flow, SMS gateway, reminders, the full payment cycle, reviews, reports, analytics, the trilingual experience (public pages and panels), discount codes, the waitlist, the public API, the customers panel, the photo gallery and the webhooks — the E2E suite boots a real browser and verifies everything from /health to SMS-code login end to end
- 🛡️ **Professional hardening (v1.12.0)**: a security header set on every web and API response (nosniff, frame protection, referrer policy, permissions policy, HSTS in production), branded RTL Persian error pages for 403/404/419/500/503 with no build dependency, SEO + OpenGraph meta with a 1280x640 preview image, secure demo cookies, config/route/view boot caching on the demo and an `npm audit fix` sweep
- 🐳 Docker (nginx + php-fpm + queue worker + MySQL + Redis) and GitHub Actions CI

## 🧱 Tech stack

| Layer | Technology |
|---|---|
| Backend | Laravel 12, PHP 8.4+ |
| Frontend | Inertia 3, Vue 3, TypeScript, Tailwind CSS 4, shadcn-vue |
| Auth & roles | Laravel Auth + Spatie Permission |
| Testing | Pest (Feature + Domain) · Vitest · Playwright E2E |
| Queue & cache | Redis (Docker) / Database |
| Calendar | Lightweight TypeScript port of jalaali-js (MIT) |

## 🚀 Quick start

Requirements: PHP 8.4+, Composer, Node 22+

```bash
git clone https://github.com/Abolfazlrwm/nobat.git
cd nobat

composer install
cp .env.example .env
php artisan key:generate

touch database/database.sqlite   # SQLite is the default database
php artisan migrate --seed       # seeds Persian demo data

npm install && npm run dev       # terminal 1
php artisan serve                # terminal 2
```

Then open `http://localhost:8000`.

### With Docker (production-like)

```bash
cp .env.docker.example .env
docker compose up -d --build
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
```

Full production deployment walkthrough, Kavenegar SMS setup and a go-live checklist: [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md)

## 🧪 Running the tests

```bash
php artisan test      # Pest tests with in-memory SQLite
npm run test:unit     # Vitest: booking, calendar and localized input
make test-e2e         # 6 Playwright scenarios — boots a seeded server on :8080
vendor/bin/pint --test
```

## 🏛️ Architecture in a nutshell

- **SlotGenerator** computes free slots from working hours (business defaults + per-staff overrides), service duration, lead time, booking horizon and existing bookings — returning the list of free staff per slot.
- **BookingService** reserves inside a single transaction: the staff row is locked with `lockForUpdate` so two concurrent requests can never grab the same slot, then the slot is re-validated against the same source of truth (SlotGenerator).
- **SMS driver contract**: `log` driver for development, **Kavenegar** driver for real traffic — switching is pure environment configuration.

## 📚 Technical docs

| Document | Contents |
| --- | --- |
| [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) | Full architecture — layers, domain services and the diagram map (in Persian) |
| [`docs/API.md`](docs/API.md) | Complete public API reference (`/api/v1`) |
| [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) | Production deployment, Kavenegar SMS setup and the go-live checklist |
| [`docs/INTERNATIONALIZATION.md`](docs/INTERNATIONALIZATION.md) | How the trilingual (fa/en/ar) layer works and how to add a fourth language |
| [`docs/OPERATIONS.md`](docs/OPERATIONS.md) | Operations runbook for a real deployment — scheduler, queue, backups, monitoring (in Persian) |

## 🗺️ Roadmap

- [x] **v1.0** — booking core, Jalali wizard, roles, 46 tests, CI & Docker
- [x] **v1.1** — live Render demo, RTL sidebar fix, Nobat branding
- [x] **v1.2** — one-click demo sign-in, Kavenegar SMS driver, deployment guide
- [x] **v1.4** — online payments (ZarinPal sandbox): Payment/Invoice/Refund models, idempotent callbacks, refunds, invoices and slot locking
- [x] **v1.5** — ratings & reviews with moderation, sales reports with CSV export, iCal export and an installable PWA
- [x] **v1.6** — fully bilingual (fa/en): language switcher, dynamic RTL↔LTR, Inter for English, server + client i18n
- [x] **v1.7** — discount codes (percent/fixed with usage caps and live validation) and a waitlist for fully booked days with a manager board
- [x] **v1.8** — analytics dashboard: KPIs with previous-period deltas, daily booking/revenue trends (7/30/90 days), peak hours, a weekday×hour heatmap and top services
- [x] **v1.9** — automatic SMS reminders 24 hours before the appointment: an hourly command plus a queued job with a send-once guarantee on the existing SMS driver
- [x] **v1.10** — token-based public API on `/api/v1`: issue/revoke tokens (only hashes stored), `me`, `businesses` and paginated filtered `appointments` — reference in [`docs/API.md`](docs/API.md)
- [x] **v1.11** — Excel (xlsx) export for reports: a pure-PHP OOXML writer with zero new dependencies (stored ZIP with crc32, RTL sheet, bold header) — covered by archive-integrity tests that verify every part's crc and offsets
- [x] **v1.13** — customers panel: the per-phone customer book with lifetime spend, the status split, the no-show rate and a full profile with the appointment history
- [x] **v1.14** — bilingual management panels (the full dashboard in fa/en) and the business photo gallery with multi-file upload, a cover photo and a lightbox
- [x] **v1.15** — a third language: Arabic (ar) with a full 501-key frontend catalog and 111 server keys, RTL layout shared with Persian, Gregorian dates with Arabic month names and Latin digits (ar-u-nu-latn)
- [x] **v1.16** — the audit ceremony: trilingual completion (English auth/validation catalog, error pages, invoices, locale-aware sms/mail/db notifications), SEO (sitemap + JSON-LD), guest self-cancel by phone, waitlist auto-promote, manager replies to reviews, gallery reordering and panel pagination
- [x] **v1.17** — the trilingual correctness bundle: a locale column on appointments, SMS in the visitor's language, calendars kept in step
- [x] **v1.18** — the throttle key is the real visitor's identity, not the edge proxy server (the IP chain)
- [x] **v1.19** — the scheduler heartbeat and a real health endpoint (`/health` replaces `/up`)
- [x] **v1.20** — link previews: server-side meta per route
- [x] **v1.21** — moving an appointment without a phone call: self-service time changes with the same phone proof
- [x] **v1.22** — a directory that answers: server-side categories and search
- [x] **v1.23** — the standing appointment: a recurring series booked in one go
- [x] **v1.24–v1.27** — the identity stage: passwordless OTP sign-in, "my appointments" as the customer's personal book, SMS addressed by account name, a step-by-step ops book
- [x] **v1.28–v1.30** — the real-money stage: ZarinPal on the real sandbox, cancel-paid with automatic refunds, Persian PDF invoices via mPDF (+ the v1.30.1 SQLite lock patch)
- [x] **v1.31** — queue and scheduler support; the Render demo uses `sync`, while the Docker deployment example uses Redis with a separate worker
- [x] **v1.32** — international SMS: the Twilio driver with E.164 and `intl` routing (Iran → Kavenegar, the world → Twilio)
- [x] **v1.33** — second-generation monitoring: `/health` with queue depth, disk space and the app version + the `nobat:doctor` command
- [x] **v1.34** — the visual panel calendar: a Jalali month with each day's real load (status counts, busy minutes, waitlist demand) and the selected day's timeline
- [x] **v1.35** — the reception booking QR: a QR of every business's public booking page with PNG download and link copy (superadmin & manager) + automated GitHub releases from tags
- [x] **v1.39** — outgoing webhooks: fan out 4 events to each business's registered URLs with HMAC-SHA256 signing, delivery history, 5 attempts with backoff and manual redelivery — signature verification guide in [`docs/API.md`](docs/API.md)
- [x] **v1.40** — security & performance hardening: a `NOBAT_TRUST_CF_IP` gate on IP pinning, throttles on the payment callback and open guest routes, `is_active` guards on the waitlist and media streaming, masked SMS numbers in logs; SQL aggregation for analytics/reports/dashboard, a composite customer index, cursor-streamed CSV exports and N+1 fixes; UX: validation errors surface in panel dialogs, a shared `ConfirmDialog` replacing native `confirm()`, icon-button a11y labels and dead-code cleanup
- [x] **v1.41** — frontend type health: `vue-tsc` from 56 errors to zero behind a permanent CI gate; a table → card mobile pattern for the five dashboard data tables (no sideways scroll, RTL-safe); and two real bugs caught on the way — the missing `isEn` destructure (a ReferenceError in the analytics heatmap) and the incomplete `invoice_pdf_url` type on the PDF invoice
- [x] **v1.42** — full keyboard navigation in the Jalali date picker: RTL-aware arrow/Home/End movement, `PageUp`/`PageDown` months and `Shift` years via a roving tabindex that stops on disabled days (+8 Vitest component tests); sessions encrypted at rest by default (`session.encrypt`) with a Feature test
- [x] **v1.43** — screen-reader accessibility for the calendar: a full Jalali `aria-label` on every day ("Thursday 15 Dey 1400") via new `weekdaysLong` keys in all three locales, `aria-current="date"` for today (+3 Vitest tests and a real-browser E2E test over the guest booking path)
- [x] **v1.44** — security & correctness review: webhook SSRF guard (https-only, public addresses, pinned IP, no redirects), CSV formula-injection protection, compare-and-set payment settlement (a repeat callback could refund a valid payment), refund-first manager cancellation, locked discount caps, unique reminders, timing-safe token login; correct "any staff" availability, paid-invoice links and transaction-safe backups; a webhook **Send test** action; a 32% smaller entry bundle (lazy EN/AR catalogs and Sentry); CodeQL and isolated E2E runs
- [x] **v1.45** — production-database & platform hardening: the full suite now runs on MySQL 8.4 in CI and found two production bugs SQLite hid (a 500 on the tracking page of paid bookings, an irreversible migration); a parallel-process race check proves one booking per slot and capped discount redemptions on a real server; CI builds the production image and boots the demo; Inertia v3 (server + client), Vite 8 and ESLint 10, `npm audit` at zero
- [x] **v1.46** — Tailwind CSS 4, verified with 24 before/after full-page screenshots (21 pixel-identical; the rest explained: ClearType antialiasing, a corrected RTL gap, fixed pagination labels); fixes found along the way: codemod variant false positives, English pages silently in Vazirmatn, and v1.45.1's shared rate-limit bucket that made bookings fail with 429 after normal browsing
- [x] **v1.47** — five colour themes (firouzeh, zafaran, anar, lajvard, khonsa) rendered server-side with no flash; a shamseh brand mark; a landing page with a live booking-flow preview and girih ornament; purposeful motion that switches off under prefers-reduced-motion; fixes for dashboard charts that were not to scale, a "booked successfully" heading on cancelled bookings, and mixed Persian/Latin digits
- [x] **v1.48** — find the first available time for the selected service and staff without reserving it; retry interrupted lookups and keep late responses out of the current day.

Have an idea? Open a [feature request](../../issues/new?template=feature_request.yml).

## 🤝 Contributing

Workflow, commit conventions and test guidelines: [`CONTRIBUTING.md`](CONTRIBUTING.md) · Vulnerability reports: [`SECURITY.md`](SECURITY.md)

## 📄 License

Released under the [MIT License](LICENSE) — © 2026 Abolfazl Ranjbaran
