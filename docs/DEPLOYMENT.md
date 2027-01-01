# 🚀 راهنمای استقرار — Nobat

سه مسیر برای بالا آوردن «نوبت» وجود دارد؛ از سریع به کامل:

| مسیر | کاربرد | زمان |
|---|---|---|
| لوکال (PHP + SQLite) | توسعه و تست | ~۵ دقیقه |
| Docker Compose | production واقعی روی سرور خودتان | ~۱۵ دقیقه |
| بلوپرینت Render | دموی عمومی رایگان | ~۵ دقیقه |

---

## ۱. حالت توسعه (لوکال)

پیش‌نیاز: PHP 8.4+, Composer, Node 22+

```bash
git clone https://github.com/Abolfazlrwm/nobat.git && cd nobat
composer install
cp .env.example .env
php artisan key:generate

touch database/database.sqlite   # دیتابیس پیش‌فرض SQLite است
php artisan migrate --seed       # داده‌های دمو فارسی ساخته می‌شوند

npm install && npm run dev       # ترمینال اول (Vite)
php artisan serve                # ترمینال دوم
```

برنامه روی `http://localhost:8000` در دسترس است. درایور پیامک به‌صورت پیش‌فرض `log` است — پیامک‌ها فقط در فایل لاگ نوشته می‌شوند.

## ۲. استقرار production با Docker Compose

استک: `nginx` ← `php-fpm` ← `mysql:8.4` / `redis:7` + یک کانتینر جدا برای worker صف (ارسال پیامک).

```bash
git clone https://github.com/Abolfazlrwm/nobat.git && cd nobat
cp .env.docker.example .env
nano .env        # حداقل: APP_URL، رمزهای db، APP_DEBUG=false
docker compose up -d --build
docker compose exec app php artisan key:generate --force
docker compose exec app php artisan migrate --seed --force
```

در محیط production، سیدر پیش‌فرض فقط نقش‌ها را می‌سازد. برای ساخت حساب‌های نمونه با رمز عمومی، `NOBAT_DEMO` را فقط روی یک نصب نمایشی و جداگانه فعال کنید. این تغییر حساب‌های موجود را حذف یا غیرفعال نمی‌کند؛ حساب‌های نمونه را در استقرارهای قبلی بررسی کنید.

بعد حساب مدیر کل سامانه و اولین کسب‌وکار را بسازید و نصب را یک بار بررسی کنید. دو دستور اول مقدارهای لازم را می‌پرسند و رمز موقت را فقط یک بار نشان می‌دهند:

```bash
docker compose exec app php artisan nobat:admin:create
docker compose exec app php artisan nobat:business:create
docker compose exec app php artisan nobat:doctor
```

جزئیات این سه دستور در [بخش ۹ راهنمای عملیات](OPERATIONS.md) آمده است.

برنامه روی پورت `8080` بالا می‌آید (`web` → nginx).

### نکته‌های مهم production

- **HTTPS**: اپلیکیشن به هدرهای `X-Forwarded-*` اعتماد می‌کند؛ TLS را با nginx خودتان (certbot) یا یک reverse proxy بیرونی پایان دهید و `APP_URL` را با `https://` تنظیم کنید. در حالت production اسکیمای https اجباری می‌شود.
- **صف**: `QUEUE_CONNECTION=redis` است و کانتینر `worker` به‌صورت دائم `queue:work` را اجرا می‌کند؛ بعد از هر استقرار جدید `docker compose exec app php artisan queue:restart` بزنید.
- **بکاپ دیتابیس**:
  ```bash
  docker compose exec db sh -c 'mysqldump -unobat -psecret nobat' > backup-$(date +%F).sql
  ```
- **آپدیت نسخه**:
  ```bash
  git pull && docker compose up -d --build
  docker compose exec app php artisan migrate --force
  ```

## ۳. پیامک با کاوه‌نگار

درایور کاوه‌نگار پشت قرارداد `App\Services\Sms\Contracts\SmsDriver` پیاده شده است؛ فعال‌سازی فقط با متغیرهای محیطی است:

```env
NOBAT_SMS_DRIVER=kavenegar
KAVENEGAR_API_KEY=your-api-key     # پنل kavenegar.com → تنظیمات → دسترسی API
KAVENEGAR_SENDER=                  # خط اختصاصی — اختیاری؛ خالی باشد از خط پیش‌فرض استفاده می‌شود
```

سپس کش کانفیگ را خالی و worker را ری‌استارت کنید:

```bash
docker compose exec app php artisan config:clear
docker compose exec app php artisan queue:restart
```

رفتار درایور:

- هر پیام با timeout ده ثانیه و حداکثر ۲ بار تلاش مجدد ارسال می‌شود.
- خطای «کلید تنظیم نشده» یا «رد شدن پیام توسط گیت‌وی» یک `RuntimeException` صادر می‌کند تا جاب `SendBookingSms` با backoff خودش (۳۰ و ۱۲۰ ثانیه) دوباره تلاش کند.
- شماره و متن پیام در بدنه‌ی درخواست POST می‌روند، نه در آدرس. کاوه‌نگار کلید API را در خود آدرس می‌خواهد، برای همین هیچ پیام خطایی آدرس، کلید یا شماره‌ی کامل گیرنده را با خودش نمی‌برد. این پیام‌ها در لاگ و جدول `failed_jobs` ذخیره می‌شوند.
- در لاگ فقط شناسه‌ی پیام و شماره‌ی ماسک‌شده‌ی گیرنده ثبت می‌شود، مثل `0912****567`. درایور Twilio هم همین کار را می‌کند.
- پوشش تست: `tests/Feature/SmsGatewayTest.php` و `tests/Feature/SmsPrivacyTest.php` (fake HTTP — بدون تماس واقعی با گیت‌وی).

## ۴. دموی رایگان روی Render

مخزن از قبل برای Render آماده است (بلوپرینت `render.yaml` + ایمیج `Dockerfile.demo`):

1. در README دکمه‌ی «Deploy to Render» را بزنید یا در داشبورد Render مسیر `New + → Blueprint` را انتخاب کنید.
2. Render خودش ایمیج دمو را می‌سازد: SQLite یک‌بارمصرف، seed داده‌های نمونه و `APP_KEY` تصادفی در هر بوت.
3. ایمیج دمو `NOBAT_DEMO=true` ست می‌کند؛ در نتیجه صفحه‌ی ورود، باکس «حساب‌های آماده‌ی دمو — ورود با یک کلیک» را نشان می‌دهد.

محدودیت‌های پلن رایگان: بعد از ۱۵ دقیقه بی‌کاری سرویس به خواب می‌رود (بازدید اول حدود یک دقیقه طول می‌کشد) و دیتابیس در هر اجرا از نو ساخته می‌شود — برای دمو عالی، برای production خیر.

### راه‌های تماس صاحب کسب‌وکار

اگر می‌خواهید بازدیدکننده‌ها از صفحه‌ی اول با شما تماس بگیرند، `NOBAT_CONTACT_URL` را هم اضافه کنید: یک صفحه‌ی `https://`، یک نشانی `mailto:` یا یک شماره‌ی `tel:`. لینک‌های دیگر نادیده گرفته می‌شوند.
برای ایمیل، `NOBAT_CONTACT_EMAIL` را بدون `mailto:` وارد کنید. اگر لینک اصلی ایمیل است، دکمه‌ی ایمیل تکرار نمی‌شود. اگر هر دو تنظیم خالی باشند، بخش تماس پنهان می‌ماند.

در دموی Render، برای انتشار تلگرام و ایمیل با هم، همین دو متغیر را در GitHub Actions به‌عنوان متغیر عمومی تنظیم کنید. لینک تلگرام باید به شکل `https://t.me/username` باشد. گردش کار `Deploy demo` را روی `main` با گزینه‌ی `sync_contacts` اجرا کنید. فقط این اجرا دو مقدار را در Render به‌روزرسانی می‌کند؛ انتشار عادی آن‌ها را تغییر نمی‌دهد.

## ۵. دموی رایگان روی Vercel

`Dockerfile.vercel` دمو را روی Container Runtime ورسل اجرا می‌کند. ورسل این فایل را خودش می‌سازد و آن را به شکل یک Function اجرا می‌کند که بعد از ۵ دقیقه بی‌کاری خاموش می‌شود و درخواست بعدی دوباره روشنش می‌کند. assetها هم در همین ساخت از سورس ساخته می‌شوند، پس هر deploy رابط کاربری همان کامیت را نشان می‌دهد.

1. در ورسل یک پروژه‌ی جدید بسازید و همین مخزن گیت‌هاب را import کنید. ورسل `Dockerfile.vercel` را پیدا می‌کند و preset «Container» را انتخاب می‌کند.
2. در تنظیمات پروژه، متغیر `APP_KEY` را برای Production و Preview اضافه کنید. مقدارش را با این دستور بسازید و در مخزن ذخیره نکنید:
   ```bash
   php -r "echo 'base64:'.base64_encode(random_bytes(32)), PHP_EOL;"
   ```
3. Deploy کنید. از این به بعد هر push به main نسخه‌ی اصلی را به‌روز می‌کند و هر PR یک پیش‌نمایش جدا می‌گیرد.

هر نمونه‌ی ورسل فایل‌های خودش را دارد و آن‌ها را با نمونه‌ی دیگری شریک نمی‌شود، برای همین هر نمونه هنگام روشن شدن دموی خودش را با SQLite و داده‌ی نمونه می‌سازد. در نتیجه:

- داده‌ها بعد از ۵ دقیقه بی‌کاری و با هر deploy از نو ساخته می‌شوند.
- اگر ترافیک آن‌قدر زیاد شود که ورسل نمونه‌ی دوم بسازد، دو بازدیدکننده ممکن است داده‌ی متفاوتی ببینند.
- زمان‌بند اجرا نمی‌شود: یادآوری پیامکی نمی‌رود و نوبت‌های پرداخت‌نشده تا ساخته شدن دوباره‌ی داده قفل می‌مانند.
- پیامک فقط در لاگ ثبت می‌شود و پرداخت در حالت sandbox زرین‌پال است.

این تنظیم فقط برای دموست. کسب‌وکار واقعی به دیتابیس ماندگار و زمان‌بند نیاز دارد (بخش ۲ و [docs/OPERATIONS.md](OPERATIONS.md)).

## ✅ چک‌لیست go-live

- [ ] `APP_ENV=production` و `APP_DEBUG=false`
- [ ] `APP_KEY` اختصاصی و ثابت (بعد از `key:generate` دیگر عوضش نکنید)
- [ ] `APP_URL` با `https://` و TLS سالم
- [ ] رمزهای MySQL و Redis از مقادیر نمونه تغییر کرده‌اند
- [ ] `NOBAT_DEMO` خاموش است (باکس دمو نباید در production دیده شود)
- [ ] worker صف در حال اجراست و بعد از دیپلوی `queue:restart` می‌خورد
- [ ] زمان‌بند فعال است (cron یا `schedule:work`) — یادآوری پیامکی و آزادسازی هولد بدون آن اجرا نمی‌شوند
- [ ] مونیتور uptime روی `GET /health` بسته شده (دیتابیس، فضای نوشتنی، ضربان زمان‌بند)
- [ ] بکاپ دوره‌ای دیتابیس فعال است و یک بار بازیابی تمرین شده

> رانبوک کامل عملیات — زمان‌بند، صف، پشتیبان‌گیری، رصد و هشدار — در
> [docs/OPERATIONS.md](OPERATIONS.md) است.
