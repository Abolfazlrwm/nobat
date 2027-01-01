# نوبت

[English](README.en.md)

نوبت سامانه‌ی نوبت‌دهی آنلاین برای کسب‌وکارهای خدماتی مثل مطب و آرایشگاه است. مشتری بدون ثبت‌نام و با گوشی نوبت می‌گیرد و کسب‌وکار نوبت‌ها، مشتری‌ها و گزارش‌ها را در یک پنل می‌بیند. یک نصب نوبت چند کسب‌وکار را جدا از هم اداره می‌کند.

[![CI](https://github.com/Abolfazlrwm/nobat/actions/workflows/ci.yml/badge.svg)](https://github.com/Abolfazlrwm/nobat/actions/workflows/ci.yml)

<p>
<img src="docs/screenshots/booking-fa.png" alt="رزرو نوبت روی گوشی به فارسی" width="270">
<img src="docs/screenshots/booking-en.png" alt="رزرو نوبت روی گوشی به انگلیسی" width="270">
</p>

<img src="docs/screenshots/calendar.png" alt="تقویم نوبت‌ها در پنل مدیر کسب‌وکار">

## دمو

[nobat-demo.onrender.com](https://nobat-demo.onrender.com)

- دمو روی پلن رایگان Render است. بعد از ۱۵ دقیقه بی‌کاری می‌خوابد و اولین بازدید بعد از آن حدود یک دقیقه طول می‌کشد.
- داده‌ها نمونه‌اند و هر بار که دمو بالا می‌آید از نو ساخته می‌شوند.
- پرداخت در حالت آزمایشی (sandbox) زرین‌پال انجام می‌شود و پیامکی فرستاده نمی‌شود.

رمز همه‌ی حساب‌ها `password` است و صفحه‌ی ورود دمو برای هر حساب یک دکمه‌ی ورود یک‌کلیکی دارد.

| نقش | ایمیل |
| --- | --- |
| مدیر کل سامانه | `admin@nobat.ir` |
| مدیر کلینیک پارس | `manager@nobat.ir` |
| پرسنل کلینیک پارس | `staff@nobat.ir` |
| مدیر سالن آفتاب | `salon@nobat.ir` |

## قابلیت‌ها

- رزرو با گوشی و بدون ثبت‌نام: خدمت، کارمند، روز و ساعت را انتخاب می‌کنید یا دکمه‌ی «پیدا کردن اولین وقت آزاد» را می‌زنید.
- تقویم جلالی و سه زبان فارسی، انگلیسی و عربی، با چیدمان راست‌به‌چپ و چپ‌به‌راست.
- پرداخت آنلاین با زرین‌پال. تا پایان مهلت پرداخت، آن نوبت به کس دیگری داده نمی‌شود.
- پیامک تأیید نوبت و یادآوری ۲۴ ساعت قبل از نوبت با کاوه‌نگار.
- پنل کسب‌وکار: تقویم نوبت‌ها، فهرست مشتری‌ها و گزارش فروش با خروجی xlsx.
- لیست انتظار برای روزهای پر، کد تخفیف و نظر مشتری بعد از نوبت.
- API با توکن در مسیر `/api/v1` ([مستندات](docs/API.md)).

## وضعیت فعلی

- هنوز هیچ کسب‌وکار واقعی از نوبت استفاده نمی‌کند.
- پرداخت و پیامک فقط در حالت آزمایشی امتحان شده‌اند، نه با حساب واقعی.
- کسب‌وکار تازه را مدیر سامانه با یک دستور می‌سازد ([راهنمای عملیات، بخش ۹](docs/OPERATIONS.md))؛ کسب‌وکارها هنوز نمی‌توانند خودشان ثبت‌نام کنند.
- نامک و تنظیمات پرداخت کسب‌وکار را هنوز نمی‌شود از داخل برنامه عوض کرد.

## اجرا روی سیستم خودتان

نوبت با Laravel 12 و PHP 8.4 در سمت سرور و Inertia، Vue 3، TypeScript و Tailwind CSS 4 در سمت مرورگر ساخته شده است. پیش‌نیازها: PHP 8.4، Composer و Node 22.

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

در ترمینال دیگری `php artisan serve` را اجرا کنید و `http://localhost:8000` را باز کنید. دستور `migrate --seed` همان داده‌ها و حساب‌های دمو را می‌سازد.

## تست و CI

```bash
php artisan test
npm run test:unit
npx playwright install chromium   # فقط بار اول
npm run test:e2e
```

CI روی هر PR و هر تغییر main این‌ها را اجرا می‌کند: Pint، PHPStan، ESLint، Prettier، بررسی نوع‌ها با vue-tsc، تست‌های Pest روی SQLite با حداقل ۸۵٪ پوشش و روی MySQL 8.4، Vitest، Playwright، و `composer audit` و `npm audit`. تصویرهای بالای همین صفحه هم در CI از داده‌ی نمونه گرفته می‌شوند.

## مستندات

بیشتر مستندات فارسی‌اند و راهنمای چندزبانه انگلیسی است.

- [راهنمای صاحب کسب‌وکار](docs/OWNER-GUIDE.md)
- [معماری](docs/ARCHITECTURE.md)
- [API](docs/API.md)
- [استقرار](docs/DEPLOYMENT.md)
- [عملیات: زمان‌بند، صف و پشتیبان‌گیری](docs/OPERATIONS.md)
- [چندزبانه](docs/INTERNATIONALIZATION.md)
- [تغییرات نسخه‌ها](CHANGELOG.md)
- [مشارکت](CONTRIBUTING.md) و [گزارش مشکل امنیتی](SECURITY.md)

## مجوز

[MIT](LICENSE)
