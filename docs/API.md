# API عمومی نوبت (v1)

API عمومی نوبت یک REST JSON توکن‌محور است: با ایمیل و رمز عبور یک **توکن Bearer** می‌گیرید و با آن به نوبت‌ها و کسب‌وکارهای خود دسترسی برنامه‌نویسی‌شده دارید. تنها هش SHA-256 توکن در سرور ذخیره می‌شود؛ خود توکن فقط یک بار هنگام ساخت نمایش داده می‌شود.

- **Base URL:** `https://nobat-demo.onrender.com/api/v1` (دمو) — برای نصب شخصی، دامنه‌ی خودتان
- **احراز هویت:** هدر `Authorization: Bearer <token>`
- **فرمت:** درخواست و پاسخ JSON؛ زمان‌ها ISO-8601 UTC
- **محدودسازی نرخ:** ساخت توکن ۱۰ درخواست در دقیقه

## ۱) گرفتن توکن

```bash
curl -X POST https://nobat-demo.onrender.com/api/v1/tokens \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{
    "email": "manager@nobat.ir",
    "password": "password",
    "device_name": "داشبورد شخصی"
  }'
```

پاسخ `201`:

```json
{
  "token": "a1B2c3D4...60 chars...",
  "name": "داشبورد شخصی",
  "created_at": "2026-11-12T03:30:00.000000Z"
}
```

خطاها: اعتبارنامه‌ی نادرست → `422` با `{"errors": {"email": ["اعتبارنامه‌ی ورود نادرست است."]}}`

> توکن ساخته‌شده به همه‌ی نقش‌های حساب شما دسترسی دارد — آن را امن نگه دارید و برای هر ابزار یک توکن جدا بسازید.

## ۲) حساب من

```bash
curl https://nobat-demo.onrender.com/api/v1/me \
  -H "Authorization: Bearer <token>" \
  -H "Accept: application/json"
```

پاسخ `200`:

```json
{
  "user": {
    "id": 2,
    "name": "رضا نیک‌پور",
    "email": "manager@nobat.ir",
    "roles": ["manager"],
    "is_super_admin": false
  }
}
```

## ۳) کسب‌وکارهای من

```bash
curl https://nobat-demo.onrender.com/api/v1/businesses \
  -H "Authorization: Bearer <token>"
```

پاسخ `200` — مدیر: کسب‌وکارهای خودش؛ ابرادمین: همه‌ی کسب‌وکارها:

```json
{
  "data": [
    {
      "id": 1,
      "name": "کلینیک سلامت پارس",
      "slug": "pars-clinic",
      "phone": "02191000000",
      "is_active": true,
      "appointments_count": 87
    }
  ]
}
```

## ۴) نوبت‌ها

```bash
curl "https://nobat-demo.onrender.com/api/v1/appointments?status=confirmed&per_page=20" \
  -H "Authorization: Bearer <token>"
```

**پارامترهای اختیاری:**

| پارامتر | توضیح |
|---|---|
| `status` | `pending` / `pending_payment` / `confirmed` / `cancelled` / `completed` / `no_show` / `expired` |
| `date` | فقط نوبت‌های یک روز، قالب `YYYY-MM-DD` |
| `business_id` | فقط برای ابرادمین — فیلتر یک کسب‌وکار |
| `per_page` | تعداد در صفحه (پیش‌فرض ۱۵، حداکثر ۱۰۰) |
| `page` | شماره‌ی صفحه |

پاسخ `200` (ساختار لاراول پیجینیت):

```json
{
  "data": [
    {
      "id": 42,
      "code": "01JDMV7S8Q3F",
      "status": "confirmed",
      "starts_at": "2026-11-13T06:30:00.000000Z",
      "ends_at": "2026-11-13T07:00:00.000000Z",
      "customer_name": "مریم احمدی",
      "customer_phone": "09121234567",
      "business": { "id": 1, "name": "کلینیک سلامت پارس", "slug": "pars-clinic" },
      "service": { "id": 3, "name": "ویزیت تخصصی" },
      "staff": { "id": 5, "name": "دکتر رضایی" }
    }
  ],
  "links": { "first": "...", "last": "...", "next": "...", "prev": null },
  "meta": { "current_page": 1, "last_page": 2, "per_page": 20, "total": 31 }
}
```

**دامنه‌ی دسترسی:** مدیر فقط نوبت‌های کسب‌وکار خودش؛ پرسنل فقط برنامه‌ی خودش؛ ابرادمین همه (با `business_id` قابل فیلتر).

## ۵) باطل‌کردن توکن

```bash
curl -X DELETE https://nobat-demo.onrender.com/api/v1/tokens/<id> \
  -H "Authorization: Bearer <token>"
```

پاسخ `200`: `{"revoked": true}` — از این لحظه هر درخواست با این توکن `401` می‌گیرد. توکن‌های دیگران `404` می‌دهند. همین کار از داشبورد → «کلیدهای API» هم ممکن است.

## کدهای وضعیت

| کد | معنا |
|---|---|
| `200` / `201` | موفق |
| `401` | توکن غایب یا نامعتبر |
| `404` | منبع متعلق به شما نیست یا وجود ندارد |
| `422` | اعتبارسنجی ناموفق |
| `429` | عبور از حد نرخ |

## مدیریت توکن از داشبورد

صفحه‌ی «کلیدهای API» در داشبورد همان کارها را بدون curl انجام می‌دهد: ساخت توکن با نام دلخواه، دیدن آخرین استفاده و باطل‌کردن فوری. توکن فقط یک بار نمایش داده می‌شود — کپی کنید و امن نگه دارید.

---

# وب‌هوک‌ها (نسخه ۱.۳۹.۰)

علاوه بر API pull-based بالا، نوبت می‌تواند رخدادها را **push** کند: هر کسب‌وکار از صفحه‌ی «وب‌هوک‌ها» در داشبورد یک یا چند URL ثبت می‌کند و نوبت رخدادهای انتخاب‌شده را با یک POST JSON به آن URL می‌فرستد.

## رخدادها

| رخداد | لحظه‌ی ارسال |
|---|---|
| `appointment.created` | ثبت هر رزرو (تک‌نوبت یا هر عضو سری) |
| `appointment.status_changed` | تغییر وضعیت از پنل — با `previous_status` |
| `appointment.rescheduled` | جابه‌جایی زمان — با `previous_starts_at` |
| `payment.confirmed` | وریفای موفق پرداخت درگاه |

## شکل payload

```json
{
    "event": "appointment.created",
    "business_id": 1,
    "data": {
        "code": "01JXXXXXX...",
        "business_slug": "clinic-pars",
        "service": "خدمت تست",
        "staff": "دکتر تست",
        "starts_at": "2026-12-02T06:30:00+00:00",
        "status": "pending",
        "customer_name": "مشتری",
        "customer_phone": "09121234567"
    }
}
```

هدرهای همراه درخواست:

| هدر | مقدار |
|---|---|
| `X-Nobat-Event` | نام رخداد، همان `event` بدنه |
| `X-Nobat-Delivery` | شناسه‌ی عددی یکتای تحویل |
| `X-Nobat-Signature` | `t=<unix timestamp>,v1=<hmac>` |

## آزمایش نقطه‌ی اتصال

دکمه‌ی «ارسال آزمایشی» در صفحه‌ی «وب‌هوک‌ها» یک رخداد `webhook.ping` با همان امضا و هدرهای رخدادهای واقعی می‌فرستد و نتیجه در گزارش تحویل‌ها ثبت می‌شود؛ برای آزمودن دسترس‌پذیری و کد تأیید امضای سمت خودتان، پیش از اولین رزرو واقعی:

```json
{
  "event": "webhook.ping",
  "business_id": 1,
  "data": { "endpoint_id": 7, "sent_at": "2026-12-07T10:00:00.000000Z" }
}
```

`webhook.ping` قابل اشتراک نیست و فقط با درخواست مدیر ارسال می‌شود (حداکثر ۶ بار در دقیقه).

## قواعد امنیتی آدرس مقصد

- فقط `https://` پذیرفته می‌شود؛ نام کاربری/رمز درون آدرس مجاز نیست.
- دامنه باید **فقط** به نشانی‌های عمومی اینترنت resolve شود. نشانی‌های خصوصی، loopback، link-local (از جمله metadata ابری `169.254.169.254`)، CGNAT، multicast، بازه‌های مستندسازی و پیشوندهای گذار IPv6 که IPv4 را حمل می‌کنند (`::ffff:0:0/96`، NAT64، 6to4، Teredo) رد می‌شوند.
- این بررسی هنگام ثبت **و** پیش از هر تحویل تکرار می‌شود؛ نشانی تأییدشده در اتصال پین می‌شود (مقاوم در برابر DNS rebinding) و ریدایرکت‌ها دنبال نمی‌شوند — پاسخ `3xx` تحویل ناموفق است.

## تأیید امضا (سمت شما)

کلید امضا هنگام ساخت نقطه‌ی اتصال یک بار نمایش داده می‌شود. امضا روی رشته‌ی `"<timestamp>.<raw body>"` با HMAC-SHA256 محاسبه شده است — دقیقاً الگوی Stripe:

```php
$parts = [];
foreach (explode(',', $request->header('X-Nobat-Signature')) as $piece) {
    [$k, $v] = explode('=', $piece, 2);
    $parts[$k] = $v;
}

$expected = hash_hmac('sha256', $parts['t'].'.'.$request->getContent(), $secret);

if (! hash_equals($expected, $parts['v1'] ?? '')) {
    abort(401); // امضا درست نیست
}

if (abs(time() - (int) $parts['t']) > 300) {
    abort(401); // پنج دقیقه‌ای کهنه است — احتمال replay
}
```

> امضا را **همیشه** با `hash_equals` مقایسه کنید (مقاوم به timing attack) و تایم‌استمپ را بررسی کنید؛ پاسخ `2xx` تحویل را موفق ثبت می‌کند و هر پاسخ دیگر یا timeout خطا می‌شود.

## تلاش مجدد

- تحویل ناموفق تا **۵ بار** تکرار می‌شود: بلافاصله، سپس با فاصله‌ی ۶۰ ثانیه، ۵ دقیقه، ۱۵ دقیقه و ۱ ساعت.
- وضعیت، تعداد تلاش، کد پاسخ و متن خطای هر تحویل در صفحه‌ی «وب‌هوک‌ها» ثبت می‌شود.
- تحویل‌های ناموفق را با دکمه‌ی «ارسال مجدد» دستی دوباره می‌توان فرستاد — یک ردیف جدید با همان payload ساخته می‌شود و تاریخچه‌ی قبلی دست‌نخورده می‌ماند.
- خاموش‌کردن یک نقطه‌ی اتصال، تحویل‌های در صف را هم بی‌اثر می‌کند (job در ابتدای اجرا وضعیت فعال‌بودن را دوباره می‌خواند).

