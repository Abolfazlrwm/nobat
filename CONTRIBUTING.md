# راهنمای مشارکت

از علاقه‌ی شما به بهبود «نوبت» متشکریم! 🎉 برای اینکه مشارکت‌ها سریع مرجع شوند، لطفاً این قراردادهای کوچک را رعایت کنید.

## گردش کار

```text
main  ◄──  develop  ◄──  feature/your-topic
```

1. از `develop` یک شاخه بسازید: `git checkout -b feature/my-feature`
2. تغییرات را با کامیت‌های منظم اعمال کنید (قرارداد پایین)
3. تست‌ها و لینت را اجرا کنید
4. Pull Request به سمت **develop** باز کنید — merge ها همیشه با `--no-ff` انجام می‌شوند
5. بعد از merge کردن، شاخه‌ی feature را حذف کنید

## پیام کامیت (Conventional Commits)

```text
<type>(<scope>): <خلاصه‌ی کوتاه به صورت imperative>

<body اختیاری: چه و چرا>
```

انواع مجاز: `feat`، `fix`، `docs`، `refactor`، `perf`، `test`، `chore`، `ci`

نمونه:

```text
fix(booking): prevent double-booking on concurrent slot requests

lockForUpdate روی رکورد پرسنل اضافه شد تا دو درخواست همزمان نتوانند
یک اسلات را رزرو کنند؛ بازبینی اسلات با همان SlotGenerator انجام می‌شود.
```

## قبل از ارسال PR این‌ها را اجرا کنید

```bash
php artisan test          # هر ۳۴۹ تست باید سبز باشد
vendor/bin/phpstan analyse --memory-limit=1G   # PHPStan سطح ۶ — صفر خطا
npm run typecheck         # vue-tsc — صفر خطا (گیت CI هم هست)
vendor/bin/pint --test    # استایل Laravel Pint
npm run lint:check        # ESLint — صفر خطا
npm run format:check      # استایل Prettier
npm run build             # بیلد Vite بدون خطا
```

## قراردادهای پروژه

- کدها، پیام‌های کامیت و مستندات: انگلیسی؛ محتوای کاربری (UI، seed، README): فارسی
- رابط کاربری کامل RTL است — از خواص منطقی Tailwind (`ms-`/`me-`/`start-`) استفاده کنید نه `ml-`/`mr-`
- تاریخ‌ها در پنل کاربری با تقویم جلالی نمایش داده می‌شوند (`app/Support/Jalali`)
- هر فیچر جدیدِ منطق کسب‌وکار باید تست Pest داشته باشد
- هر مسیر جدید باید در `tests/Support/TenantWorld.php` دسته‌بندی شود و تست جداسازی کسب‌وکارها را داشته باشد؛ وگرنه `RouteInventoryTest` در CI خطا می‌دهد
- migration ها را با `php artisan make:migration` بسازید و هرگز migration های موجود را ویرایش نکنید

## گزارش باگ و پیشنهاد فیچر

لطفاً به‌جای issue خالی از قالب‌های آماده استفاده کنید:
[گزارش باگ](../../issues/new?template=bug_report.yml) · [پیشنهاد فیچر](../../issues/new?template=feature_request.yml)

## امنیت

آسیب‌پذیری‌ها را عمومی گزارش نکنید — راهنمای [`SECURITY.md`](SECURITY.md) را ببینید.

### پیش از انتشار

- نسخهٔ برنامه در `config/app.php` و تازه‌ترین عنوان نسخه‌دار در `CHANGELOG.md` باید با تگ انتشار یکسان باشند. این شرط در آزمون `/health` بررسی می‌شود.
- دمو برخلاف تصویر تولید، Node ندارد و خروجی کامیت‌شده‌ی `public/build` را سرو می‌کند. CI روی هر PR همین خروجی را تازه می‌سازد، اگر با نسخه‌ی کامیت‌شده فرق داشته باشد هشدار «Stale demo bundle» می‌دهد و خروجی تازه را با نام `demo-build` آپلود می‌کند. پیش از تگ‌گذاری، محتوای آن artifact را جایگزین `public/build` کنید (همراه حذف فایل‌هایی که دیگر نیستند) و کامیت کنید؛ یا اگر وابستگی‌ها را نصب کرده‌اید، `npm run build` را اجرا کنید.
- روی کامیت نهایی، گام «Compare the committed demo bundle with this build» در CI باید بگوید خروجی کامیت‌شده با build یکی است (یا محلی: `npm run check:demo-build`).

### Browser tests

After installing Composer and npm dependencies, run `npx playwright install chromium`,
`npm run build`, then `npm run test:e2e`. The launcher creates a disposable SQLite
database, app key, and log directory for each run. It never resets your development
database, edits your environment file, or attaches to an existing server. Leave
loopback port 8080 free, or choose another with `NOBAT_E2E_PORT`. To select individual specs, pass arguments after `--`.
If the Chromium download is unavailable, set `NOBAT_E2E_CHANNEL=chrome` to use an installed Google Chrome.

### Database compatibility and concurrency

The suite runs on SQLite by default; CI also runs it on MySQL 8.4. To reproduce
locally against a disposable MySQL database (its name must contain `test`):

```bash
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=nobat_test \
DB_USERNAME=root DB_PASSWORD=... vendor/bin/pest
php scripts/concurrency-check.php 12   # destructive: migrate:fresh on that database
```

`scripts/concurrency-check.php` refuses production, SQLite and database names
without `test`. New migrations must roll back cleanly on both engines.

### Visual checks for styling changes

Styling migrations (Tailwind upgrades, theme or layout refactors) are checked
pixel by pixel. `e2e/visual.spec.ts` captures full-page screenshots of the
public pages (fa/en, dark, mobile), every dashboard page and the super-admin
view, and only runs when `NOBAT_VISUAL_DIR` is set:

```bash
NOBAT_VISUAL_DIR=/tmp/before npm run test:e2e -- e2e/visual.spec.ts   # on main
NOBAT_VISUAL_DIR=/tmp/after  npm run test:e2e -- e2e/visual.spec.ts   # on your branch
```

Compare the two directories on the same machine (font rasterisation differs
between operating systems, so screenshots are not committed as baselines).
Two runs of the same build are pixel-identical, so every difference is caused
by the change under review.
