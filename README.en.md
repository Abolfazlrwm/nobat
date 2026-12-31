# Nobat

[فارسی](README.md)

Nobat is an online booking system for service businesses such as clinics and salons. Customers book from their phone without creating an account, and the business sees its appointments, customers and reports in one panel. One Nobat installation runs several businesses, kept separate from each other.

[![CI](https://github.com/Abolfazlrwm/nobat/actions/workflows/ci.yml/badge.svg)](https://github.com/Abolfazlrwm/nobat/actions/workflows/ci.yml)

<p>
<img src="docs/screenshots/booking-fa.png" alt="Booking on a phone in Persian" width="270">
<img src="docs/screenshots/booking-en.png" alt="Booking on a phone in English" width="270">
</p>

<img src="docs/screenshots/calendar.png" alt="Appointment calendar in the business manager panel">

## Demo

[nobat-demo.onrender.com](https://nobat-demo.onrender.com)

- The demo runs on Render's free plan. It sleeps after 15 minutes without visits, and the first visit after that takes about a minute.
- The data is sample data and is rebuilt every time the demo starts.
- Payments use the ZarinPal sandbox, and no SMS is sent.

Every account uses the password `password`, and the demo sign-in page has a one-click button for each account.

| Role | Email |
| --- | --- |
| Super admin | `admin@nobat.ir` |
| Manager, Pars Clinic | `manager@nobat.ir` |
| Staff, Pars Clinic | `staff@nobat.ir` |
| Manager, Aftab Salon | `salon@nobat.ir` |

## Features

- Booking from a phone without an account: choose a service, staff member, day and time, or press "Find the first available time".
- Jalali calendar and three languages, Persian, English and Arabic, with right-to-left and left-to-right layouts.
- Online payment with ZarinPal. Until the payment deadline passes, the slot is not given to anyone else.
- SMS booking confirmation and a reminder 24 hours before the appointment, through Kavenegar.
- Business panel: appointment calendar, customer list and sales reports with xlsx export.
- Waitlist for full days, discount codes and customer reviews after the appointment.
- Token-based API under `/api/v1` ([documentation](docs/API.md)).

## Current status

- No real business uses Nobat yet.
- Payment and SMS have only been tried in test mode, not with real accounts.
- The platform admin creates each new business with a console command ([operations guide, section 9](docs/OPERATIONS.md)); businesses cannot sign up by themselves yet.
- A business's booking address and payment settings cannot be changed from inside the app yet.

## Run it locally

Nobat is built with Laravel 12 and PHP 8.4 on the server and Inertia, Vue 3, TypeScript and Tailwind CSS 4 in the browser. Requirements: PHP 8.4, Composer and Node 22.

```bash
git clone https://github.com/Abolfazlrwm/nobat.git
cd nobat
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
npm install
npm run dev
```

Run `php artisan serve` in another terminal and open `http://localhost:8000`. `migrate --seed` creates the same sample data and accounts as the demo.

## Tests and CI

```bash
php artisan test
npm run test:unit
npx playwright install chromium   # first time only
npm run test:e2e
```

On every PR and every change to main, CI runs: Pint, PHPStan, ESLint, Prettier, type checking with vue-tsc, Pest tests on SQLite with at least 85% coverage and on MySQL 8.4, Vitest, Playwright, and `composer audit` and `npm audit`. The images at the top of this page are also captured in CI from the sample data.

## Documentation

Most documents are in Persian; the internationalization guide is in English.

- [Guide for business owners](docs/OWNER-GUIDE.md)
- [Architecture](docs/ARCHITECTURE.md)
- [API](docs/API.md)
- [Deployment](docs/DEPLOYMENT.md)
- [Operations: scheduler, queue and backups](docs/OPERATIONS.md)
- [Internationalization](docs/INTERNATIONALIZATION.md)
- [Changelog](CHANGELOG.md)
- [Contributing](CONTRIBUTING.md) and [reporting a security issue](SECURITY.md)

## License

[MIT](LICENSE)
