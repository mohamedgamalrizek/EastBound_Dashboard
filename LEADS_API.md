# FLOWTT — Leads API v1

## التفعيل

من **Settings → System Settings → API & integrations** اضغط **Generate key** ثم انسخ المفتاح.
الإدارة تتطلب صلاحية `manageSettings`. حساب CEO لا يستطيع عرض المفتاح أو تغييره.
يمكن عرض المفتاح الحالي ونسخه، أو تجديده، أو تعطيل التكامل. التجديد يلغي المفتاح القديم فورًا؛ حدّثه في جميع المواقع المتصلة.
المفتاح محفوظ مشفرًا، والتحقق من الطلبات يتم باستخدام بصمته، ولا يظهر ضمن بيانات الصفحات العامة.

## Endpoint

```text
POST {{base_url}}/api/v1/leads
```

في Herd اضبط `base_url` على `http://flowtt.test`. عند استخدام `php artisan serve` يكون عادة `http://localhost:8000`. في الاستضافة استخدم نطاق النظام الفعلي عبر HTTPS.

```http
Accept: application/json
Content-Type: application/json
X-App-Key: YOUR_KEY_FROM_SETTINGS
```

المفتاح `X-App-Key` مطلوب دائمًا حتى لو كان المستخدم مسجل الدخول.
الربط من **backend الموقع المصدر**؛ لا تضع المفتاح في JavaScript المتاح للزوار. لا يحتاج الطلب إلى session أو CSRF token. لا تضع المفتاح في الرابط.

## Body

```json
{
  "full_name": "Ahmed Hassan",
  "email": "ahmed@example.com",
  "phone": "+201000000000",
  "website": "Egypt Tours",
  "language": "English",
  "country": "Egypt",
  "campaign_source": "Google Ads",
  "subject": "Tour packages",
  "destinations": "Cairo, Luxor",
  "from_date": "2026-11-01",
  "to_date": "2026-11-07",
  "duration": 7,
  "adults": 2,
  "children": 0,
  "budget": "high",
  "budget_amount": 3000,
  "value": 2500,
  "comments": "عايز برنامج شامل الإقامة",
  "created_at": "2026-10-16 10:00:00"
}
```

كل حقول الـBody اختيارية. إرسال `{}` ينشئ Lead جديدًا ينتظر التعيين. عند غياب الاسم يظهر `Unnamed lead`، وعند غياب اللغة أو عدد البالغين يُستخدم `English` وبالغ واحد.

التواريخ الماضية مقبولة لاستيراد طلبات موجودة، لذلك المثال صالح رغم أن تاريخ الرحلة قد مضى.

| الحقل | مطلوب | القواعد والربط بالنظام |
|---|---|---|
| full_name | لا | اسم العميل، حتى 255 حرفًا → name |
| email | لا | بريد صالح حتى 255 حرفًا؛ يحول لحروف صغيرة |
| phone | لا | نص حتى 50 حرفًا، احتفظ بعلامة + |
| website | لا | اسم الموقع المصدر حتى 255 حرفًا، وليس بالضرورة URL |
| language | لا | English / Spanish / Italian / French |
| country | لا | حتى 100 حرف |
| campaign_source | لا | حتى 255 حرفًا → source؛ الافتراضي Organic Leads |
| subject | لا | حتى 255 حرفًا → Interest |
| destinations | لا | نص حتى 255 حرفًا → Destination |
| from_date | لا | YYYY-MM-DD → Arrival |
| to_date | لا | YYYY-MM-DD، بعد الوصول عند إرسال التاريخين → Departure |
| duration | لا | عدد صحيح من 0 إلى 3661؛ أيام الرحلة شاملة يومي الوصول والمغادرة؛ تُحسب عند توفر التاريخين، ولو أُرسلت معهما يجب أن تطابقهما |
| adults | لا | عدد صحيح من 0 إلى 1000 |
| children | لا | عدد صحيح من 0 إلى 1000؛ الافتراضي 0 |
| budget | لا | وصف نصي حتى 100 حرف مثل high؛ يظهر كـSource budget، وليس مبلغًا |
| budget_amount | لا | ميزانية العميل بالدولار → Client budget؛ الافتراضي 0 |
| value | لا | سعر الرحلة بالدولار → Trip price؛ الافتراضي 0 |
| comments | لا | حتى 10000 حرف → Trip notes & preferences |
| created_at | لا | تاريخ إنشاء الطلب عند المصدر بصيغة YYYY-MM-DD HH:mm:ss، بتوقيت التطبيق UTC. لا يقبل المستقبل |
| hotel_level | لا | 5 Stars Luxury / 4 Stars Superior / Boutique / Nile Cruise |

المبالغ `value` و`budget_amount` تقبل رقمًا أو نصًا رقميًا، من 0 إلى 1,000,000,000 وبحد أقصى منزلتين عشريتين، بدون علامة عملة أو فواصل آلاف. تحفظ داخليًا بالسنت بدقة.
الرحلة حدها الأقصى 3661 يومًا. المثال 7 أيام و6 ليالي. عند غياب أحد التاريخين، تُستخدم المدة المرسلة إن توفرت. إذا تعذر تحديد المدة، يُرجع الرد `duration: null` و`nights: null`.

`created_at` القادم من المصدر يحفظ في `source_created_at` ويظهر في صفحة الليد. وقت استلام السيستم هو `created_at` الداخلي ويستخدم في التقارير.
لا ترسل `owner_id` أو `stage` أو `assigned_at` أو `price_cents` أو `payments`: هذه بيانات تديرها دورة النظام ويُرفض تعيينها عبر هذا الـAPI. الحقول الأخرى غير المعروفة يتم تجاهلها.

## دورة العمل

الطلب الصحيح ينشئ Lead بحالة `new`، بدون owner وبدون assignment timer.
يظهر في **Assign Leads** للمدير، مع المصدر والموقع وبيانات الرحلة. عند تعيين موظف يبدأ مسار المتابعة والصلاحيات والـSLA الموجود بالفعل. لا ينشئ API مستخدمًا أو فاتورة أو Sales Order.

## الاستجابة

إنشاء جديد: **201 Created**

```json
{
  "data": {
    "id": 123,
    "reference": "L-123",
    "stage": "new",
    "assignment_status": "waiting_for_assignment",
    "duration": 7,
    "nights": 6,
    "received_at": "2026-12-12T10:00:00+00:00",
    "source_created_at": "2026-10-16 10:00:00"
  },
  "message": "Lead created successfully."
}
```

الأرقام والتوقيت في المثال توضيحية. لا تتضمن الاستجابة بيانات العملاء الشخصية أو صلاحيات النظام.

## إعادة الإرسال

كل POST صحيح ينشئ lead جديدًا ويرجع **201**، حتى لو نفس البيانات أو البريد أو الهاتف اتبعتوا قبل كده. تجنب إعادة إرسال نفس الطلب بالخطأ من الموقع المصدر.

## الأخطاء والحدود

| HTTP | المعنى |
|---|---|
| 400 | JSON غير صالح أو الجسم ليس object |
| 401 | X-App-Key مفقود أو خاطئ أو التكامل معطل |
| 413 | الجسم أكبر من 64 KB |
| 415 | Content-Type ليس application/json |
| 422 | بيانات غير صالحة؛ التفاصيل في errors |
| 429 | تجاوز 60 طلبًا في الدقيقة لكل IP؛ انتظر قيمة Retry-After |

```json
{
  "message": "The email field must be a valid email address.",
  "errors": {
    "email": ["The email field must be a valid email address."]
  }
}
```

تحقق من status والحقول بدل الاعتماد على نص الرسالة. لا تعد المحاولة تلقائيًا مع 401 أو 422 قبل تصحيح السبب.

## تجربة Postman

1. Import الملف `FLOWTT-Leads.postman_collection.json`.
2. من Variables اضبط `base_url` على عنوان السيستم، و`app_key` على المفتاح الذي ولدته من الإعدادات.
3. افتح **Create lead** واضغط Send. هذه العملية تنشئ بيانات فعلية في قاعدة البيانات التي تشير إليها base_url.
4. الاستجابة الصحيحة `201`. كل مرة تضغط Send يتم إنشاء lead جديد.
5. الطلبان الآخران يختبران مفتاحًا خاطئًا ومدة غير متطابقة، ولا ينشئان leads.

الملف لا يحتوي مفتاحًا فعليًا. لا تنشر نسخة مصدّرة بعد إضافة المفتاح إليها.

## مثال cURL

```bash
curl --request POST 'http://flowtt.test/api/v1/leads' \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --header 'X-App-Key: REPLACE_WITH_YOUR_KEY' \
  --data '{"full_name":"Ahmed Hassan","email":"ahmed@example.com","phone":"+201000000000","website":"Egypt Tours","language":"English","destinations":"Cairo, Luxor","from_date":"2026-11-01","to_date":"2026-11-07","adults":2,"children":0,"value":2500}'
```

## بعد Regenerate أو عند ظهور 401

بعد توليد مفتاح جديد انسخه ثم استبدل قيمة `app_key` في Postman. تأكد أن هيدر `X-App-Key` قيمته `{{app_key}}` وأنه غير مكرر. لو عندك Environment فيها متغير بنفس الاسم، حدّثه أيضًا أو احذفه لأنه قد يتغلب على متغير الـCollection. لا تضف `Bearer` أو علامات اقتباس إلى المفتاح. المفتاح القديم يُرفض فور التجديد.

لو المتصفح منع النسخ، زر Copy يحاول طريقة بديلة على HTTP. وإذا منع المتصفح الطريقتين، يتم تحديد النص تلقائيًا لنسخه بـCtrl+C أو ⌘C.
