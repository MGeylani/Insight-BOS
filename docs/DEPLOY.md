# نشر Insight BOS على Plesk

## كيف يعمل النشر

1. كل دفعة إلى فرع `main` تشغّل GitHub Actions: تثبيت الحزم، بناء الواجهة، تشغيل الاختبارات.
2. إذا نجحت الاختبارات، يُنشأ فرع `deploy` فيه نسخة جاهزة للتشغيل (مع `vendor` والواجهة المبنية).
3. Plesk يسحب فرع `deploy` فقط، فلا يحتاج الخادم إلى Composer أو Node.
4. **بيئتان:** موقع الاختبار `test.insightpromedia.com` يسحب `deploy` (يتحدّث مع كل دمج في `main`). موقع الإنتاج `bos.insightpromedia.com` يسحب فرع `release`، وهذا لا يتحرك إلا يدوياً بعد تجربة النسخة على موقع الاختبار (انظر «بيئة الإنتاج» أدناه).

> قبل أول تشغيل: في GitHub افتح Settings ← Actions ← General ← Workflow permissions، واختر **Read and write permissions**.

## الإعداد لأول مرة (test.insightpromedia.com)

1. **Plesk ← الدومين ← Laravel** (من صفحة Get Started).
2. اختر التثبيت من مستودع Git:
   - الرابط: `https://github.com/MGeylani/Insight-BOS.git`
   - الفرع: `deploy`
   - المستودع خاص: سيعرض Plesk **مفتاح SSH عام**. أضفه في GitHub: Settings ← Deploy keys ← Add deploy key (قراءة فقط).
3. جذر الموقع (Document root): `httpdocs/public` (يضبطه Laravel Toolkit تلقائياً).
4. إصدار PHP: 8.4.
5. ملف `.env` (من Laravel Toolkit ← Environment): انسخ `.env.example` ثم عدّل:

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://test.insightpromedia.com
DB_CONNECTION=mariadb
DB_HOST=localhost
DB_DATABASE=...        # من Plesk ← Databases
DB_USERNAME=...
DB_PASSWORD=...
MAIL_FROM_ADDRESS=no-reply@insightpromedia.com   # البريد الصادر نفسه يُضبط من «الإعدادات ← البريد الصادر» (انظر أدناه)
ADMIN_NAME="محمد نور"
ADMIN_EMAIL=...
ADMIN_PASSWORD=...     # احذفه من الملف بعد أول دخول
```

6. من Laravel Toolkit ← Artisan، نفّذ بالترتيب:

```
key:generate --force
migrate --force
db:seed --force
storage:link
config:cache
route:cache
view:cache
```

7. **النشر التلقائي:** في Plesk ← Git للدومين، فعّل «Automatic deployment» وانسخ رابط Webhook، ثم أضفه في GitHub: Settings ← Webhooks ← Add webhook (Content type: `application/json`، الحدث: push).
8. **أوامر بعد كل سحب** (Plesk ← Git ← Additional deployment actions):

```
php artisan migrate --force
php artisan db:seed --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

9. **المهام المجدولة:** فعّل Scheduler من Laravel Toolkit (يشغّل `php artisan schedule:run` كل دقيقة).

## بعد أول دخول

- غيّر كلمة مرور المدير من «حسابي»، واحذف `ADMIN_PASSWORD` من `.env`.
- أدخل أسعار صرف اليوم من «العملات وأسعار الصرف».
- راجع بيانات الشركة وتصنيفات الخدمات.
- أنشئ حسابات الفريق من «المستخدمون».

## ربط التخزين السحابي (المرحلة 2، الخطوة 6)

اختر المزود من «الإعدادات ← التخزين السحابي» واحفظ، ثم اربط الحساب. مزودو OAuth يحتاجون تطبيقاً تنشئه مرة واحدة ومفاتيحه في `.env` على الخادم. رابط إعادة التوجيه يظهر في صفحة الإعدادات، وصيغته:
`https://test.insightpromedia.com/settings/storage/callback/<google_drive|onedrive|dropbox>`

**Google Drive** — [Google Cloud Console](https://console.cloud.google.com/):
1. أنشئ مشروعاً، وفعّل **Google Drive API** (APIs & Services ← Library).
2. OAuth consent screen: النوع Internal إن كان حساب Google Workspace، وأضف النطاق `.../auth/drive.file`.
3. Credentials ← Create credentials ← OAuth client ID ← Web application، وأضف رابط إعادة التوجيه أعلاه.
4. في `.env`: `GOOGLE_DRIVE_CLIENT_ID=` و`GOOGLE_DRIVE_CLIENT_SECRET=`.

**OneDrive** — [Microsoft Entra](https://entra.microsoft.com/) ← App registrations ← New registration:
1. الحسابات المدعومة: حسب حسابك (للحساب المؤسسي فقط اختر «Single tenant» وضع معرّف المستأجر في `ONEDRIVE_TENANT`).
2. Redirect URI من نوع Web = الرابط أعلاه.
3. Certificates & secrets ← New client secret. API permissions ← Microsoft Graph (Delegated): `Files.ReadWrite`، `User.Read`، `offline_access`.
4. في `.env`: `ONEDRIVE_CLIENT_ID=` (Application ID) و`ONEDRIVE_CLIENT_SECRET=` (قيمة السر لا معرّفه) و`ONEDRIVE_TENANT=common`.

**Dropbox** — [App Console](https://www.dropbox.com/developers/apps) ← Create app:
1. Scoped access، والنوع App folder (الأسلم) أو Full Dropbox.
2. Permissions: `account_info.read`، `files.metadata.read`، `files.metadata.write`، `files.content.read`، `files.content.write` ثم Submit.
3. Settings ← Redirect URIs: أضف الرابط أعلاه.
4. في `.env`: `DROPBOX_APP_KEY=` و`DROPBOX_APP_SECRET=`.

**WD My Cloud** — لا يحتاج مفاتيح: فعّل الوصول عن بُعد/WebDAV على الجهاز، ثم أدخل العنوان واسم المستخدم وكلمة المرور في صفحة الإعدادات.

بعد تعديل `.env` نفّذ `config:cache` من Laravel Toolkit. ارفع حدود PHP في Plesk (PHP Settings) لتناسب «الحد الأقصى لحجم الملف»: `upload_max_filesize` و`post_max_size` (مثلاً 512M)، و`max_execution_time` (مثلاً 600) لأن الرفع إلى الخدمة يتم أثناء الطلب. الملفات التي يفشل رفعها يُعاد رفعها كل 10 دقائق عبر Scheduler.


## بيئة الإنتاج (bos.insightpromedia.com)

الإنتاج نسخة ثانية مستقلة على Plesk: دومين آخر، قاعدة بيانات أخرى، وملف `.env` آخر. موقع الاختبار يبقى لتجربة كل مرحلة قبل نقلها.

### الإعداد لأول مرة

1. في Plesk أنشئ الدومين `bos.insightpromedia.com` وقاعدة بيانات **فارغة** له (MariaDB).
2. Plesk ← الدومين ← Laravel ← التثبيت من Git: المستودع نفسه، والفرع **`release`** (لا `deploy`). أضف مفتاح SSH الذي يعرضه Plesk كـ Deploy key ثانٍ في GitHub.
   - أول مرة: أنشئ الفرع بتشغيل «Promote to production» (الفقرة التالية) قبل ربط Plesk.
3. PHP 8.4، وجذر الموقع `httpdocs/public`، وحدود PHP كما في موقع الاختبار (`upload_max_filesize`، `post_max_size`، `max_execution_time`).
4. ملف `.env`: انسخه من موقع الاختبار ثم غيّر:

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://bos.insightpromedia.com
APP_KEY=                 # يُولَّد من جديد (key:generate) ولا يُنسخ من الاختبار
LOG_LEVEL=warning
DB_DATABASE=...          # قاعدة الإنتاج
DB_USERNAME=...
DB_PASSWORD=...
SESSION_SECURE_COOKIE=true
ADMIN_EMAIL=...
ADMIN_PASSWORD=...       # احذفه بعد أول دخول
BACKUP_PASSWORD=...      # كلمة مرور تشفير النسخ الاحتياطية؛ احفظها خارج الخادم
BACKUP_KEEP_DAYS=14
QUEUE_CONNECTION=database   # الأعمال في الخلفية (رفع الملفات الكبيرة)، يفرغها الـ Scheduler كل دقيقة
CACHE_STORE=database
```

5. Artisan بالترتيب: `key:generate --force`، `migrate --force`، `db:seed --force` (بيانات أساسية فقط: العملات، التسلسلات، قوالب الصلاحيات، أنواع الإجازات، فئات الأصول، حساب المدير. لا بيانات تجريبية)، `storage:link`، `config:cache`، `route:cache`، `view:cache`.
6. فعّل Scheduler من Laravel Toolkit (`schedule:run` كل دقيقة). بدونه لا تذكيرات ولا أتمتة ولا نسخ احتياطي.
7. النشر التلقائي والأوامر بعد كل سحب: كما في موقع الاختبار (الخطوتان 7 و8 أعلاه)، على الفرع `release`.
8. تطبيقات OAuth للتخزين: أضف رابط إعادة التوجيه للنطاق النهائي إلى التطبيق نفسه (أو أنشئ تطبيقاً للإنتاج):
   `https://bos.insightpromedia.com/settings/storage/callback/<google_drive|onedrive|dropbox>`، وضع المفاتيح في `.env` ثم `config:cache`. اربط المزود من «الإعدادات ← التخزين السحابي».
9. ادخل بحساب المدير، ثم: بيانات الشركة، أسعار الصرف، إعدادات الدوام، الاستيراد من Excel (العملاء، الخدمات، الموظفون، الأصول، الأرصدة)، ومنح الصلاحيات من القوالب.
10. «الإعدادات ← البريد الصادر»: أدخل SMTP (انظر «البريد الصادر» أدناه)، احفظ، وأرسل رسالة تجربة.
11. افتح «الإعدادات ← حالة النظام»: يجب أن تكون كل البنود خضراء. اضغط «نسخة احتياطية الآن» وتأكد أنها وصلت إلى خدمة التخزين.

### نقل نسخة إلى الإنتاج

1. ادمج في `main` ← تُبنى على `deploy` ← جرّبها على موقع الاختبار.
2. GitHub ← Actions ← **Promote to production** ← Run workflow ← اكتب `release`. ينسخ بناء `deploy` الحالي إلى `release`، وPlesk الإنتاج يسحبه ويشغّل أوامر ما بعد السحب (`migrate --force` …).
3. راجع «حالة النظام» في الإنتاج: رقم الإصدار يطابق آخر دمج، ولا أخطاء جديدة.

بديل يدوي لمن يملك المستودع محلياً: `git fetch origin && git push origin origin/deploy:release --force`.

## البريد الصادر (Plesk)

1. Plesk ← Mail ← أنشئ الصندوق `no-reply@insightpromedia.com` بكلمة مرور قوية (يكفي حجم صغير؛ لا أحد يقرأه).
2. Plesk ← Mail ← Mail Settings للنطاق: فعّل **DKIM**، وتأكد من سجلات **SPF** و**DMARC** في DNS (إن كان DNS خارج Plesk فانسخها إلى مزود النطاق). بدونها تذهب الرسائل إلى «غير المرغوب».
3. في Insight BOS ← «الإعدادات ← البريد الصادر»: الخادم `mail.insightpromedia.com` (أو اسم الخادم في شهادة Plesk)، **SSL 465** (أو STARTTLS 587)، اسم المستخدم = العنوان كاملاً، كلمة مرور الصندوق، المرسِل `no-reply@insightpromedia.com` باسم «Insight Media BOS». فعّل «الإرسال عبر SMTP» واحفظ.
4. «رسالة تجربة» تُرسل فوراً وتُظهر خطأ الاتصال إن وُجد. إن ظهر خطأ شهادة فاستخدم اسم الخادم الذي صدرت له شهادة Plesk.
5. كل رسالة تمر بصندوق صادر يفرغه `mail:send` كل دقيقة (لا Queue)، فالـ Scheduler شرط. المرسل والفاشل في «حالة النظام» مع «إعادة الإرسال» (السجل يُحفظ سنة). لتخفيف الحمل أو إيقاف البريد عن الموظفين: «البريد الصادر ← الرسائل التلقائية».
6. كلمة مرور SMTP مخزّنة مشفّرة بـ `APP_KEY`: إن تغيّر المفتاح فأعد إدخالها. في الإنتاج أدخل الإعداد من جديد (لا يُنسخ من الاختبار إلا مع قاعدة البيانات).
7. **موقع الاختبار:** تذكير العملاء بالتسليمات مفعّل افتراضياً ويُرسل لحسابات البوابة الحقيقية. إن كان في بيانات الاختبار بريد عميل حقيقي فأوقفه من «البريد الصادر ← الرسائل التلقائية» (أو أوقف البريد التلقائي كله) قبل تفعيل SMTP.

## التوقيع الرقمي للوثائق المالية

1. **الوضع الداخلي افتراضي:** الورقة تحمل «وثيقة موقّعة رقمياً» ورمز التحقق فقط، والتحقق لمدير النظام ولمن يُمنح «المالية ← التحقق من الوثائق الموقّعة». بعد الإطلاق يُفعَّل «التحقق العام» من «بيانات الشركة ← التوقيع الرقمي للوثائق المالية»، فيُطبع رمز QR يفتح `APP_URL/verify/<الرمز>`: يجب أن يكون `APP_URL` الدومين الحقيقي (`https://bos.insightpromedia.com`) قبل تفعيله.
2. التوقيع مشتق من `APP_KEY`. إن تغيّر المفتاح تبقى الوثائق القديمة قابلة للتحقق (تظهر «وُقّعت بمفتاح سابق») لكن بلا فحص تشفيري لها؛ لا تغيّر المفتاح في الإنتاج، وانقله مع النسخة الاحتياطية (`env.txt`).
3. يحتاج حزمة `mpdf/qrcode` (مضافة في `composer.json`، ويثبّتها CI في فرع `deploy`).

## الأداء والمراقبة

قِيس الأداء ببيانات سنة كاملة (المرحلة 11) على MariaDB 10.11: 30 موظفاً، 80 عميلاً، 240 مشروعاً، 14 ألف مهمة، 41 ألف تسجيل وقت، 1200 فاتورة، 840 سند قبض، 3 آلاف مصروف، 60 ألف رسالة دردشة، 25 ألف إشعار، 7800 يوم حضور، 60 ألف سطر تدقيق. الزمن هو الوسيط لثلاث محاولات، داخل الخادم (بلا الشبكة)، لمدير بصلاحيات واسعة:

| الصفحة | قبل | بعد |
|---|---|---|
| تقرير صحة المشاريع | 3.3 ث · 941 استعلاماً | 0.2 ث · 34 |
| لوحة المالية | 1.25 ث · 55 | 0.31 ث · 42 |
| تقارير المالية (الربحية حسب المشروع) | 1.05 ث (3.1 ث للحساب نفسه) | 0.25 ث |
| المشاريع | 0.19 ث · 127 | 0.03 ث · 27 |
| عملي | 0.11 ث · 74 | 0.06 ث · 55 |
| الحضور | 0.06 ث · 92 | 0.02 ث · 20 |
| لوحة القيادة: بطاقتا المالية والإيراد 12 شهراً | 0.36 ث و0.32 ث | 7 و1 ملّي ث (من الكاش) |
| جلب الدردشة (كل 4 ثوانٍ لكل شخص) | 21 ملّي ث | 0.6 ملّي ث |
| كل صفحة: المؤقت الجاري في الرأس | 12 ملّي ث (مسح الجدول) | أقل من 1 |

أثقل ما بقي: قائمة المهام بألف مهمة مفتوحة 0.33 ث، تقرير المهام PDF 1.15 ث، قسائم 29 موظفاً PDF 1.1 ث، تصدير المهام 0.8 ث. لا شيء يتجاوز ثانيتين، فلم يُنقل شيء منها إلى الخلفية (المبدأ: لا مكوّن قبل أن يثبت القياس الحاجة). الاستثناء: **رفع الملفات الأكبر من 5 ميغابايت** إلى التخزين السحابي (زمنه شبكة لا خادم) صار في الخلفية.

**إعادة القياس** (على نسخة تجريبية، لا على الإنتاج؛ الأمران يرفضان العمل بـ `APP_ENV=production`):

```
php artisan bos:volume --fresh          # يمسح قاعدة البيانات ويملؤها ببيانات سنة (--scale=0.1 لتجربة سريعة)
php artisan bos:measure                 # الصفحات الرئيسية كمدير: الزمن، عدد الاستعلامات، أبطأ استعلام
php artisan bos:measure staff5@volume.test --url=/my-work --url=/tasks
```

**الطابور (الأعمال في الخلفية):** `QUEUE_CONNECTION=database`، والـ Scheduler يشغّل كل دقيقة `queue:work --stop-when-empty --max-time=50` (يخرج فوراً إن لم يكن شيء)، فلا حاجة لعامل دائم على Plesk. ما يتأخر أكثر من 10 دقائق أو يفشل يظهر في «حالة النظام». حدّ الرفع في الخلفية: `BACKGROUND_UPLOAD_MB` (افتراضياً 5).

**المراقبة داخل النظام:** «الإعدادات ← حالة النظام ← الأداء والطابور»: كل طلب أبطأ من ثانيتين (`SLOW_REQUEST_MS`) يُسجَّل بمساره وعدد استعلاماته وأبطأ استعلام، وكل استعلام أبطأ من نصف ثانية (`SLOW_QUERY_MS`) بنصه بلا القيم، في `storage/logs/slow.log` (14 يوماً) وآخر 40 طلباً في الصفحة.

**اختبار الحمل (يدوياً، على موقع الاختبار، قبل الإطلاق):** `scripts/load/bos.js` (k6) يحاكي 30 شخصاً لمدة 10 دقائق، لكل منهم الدردشة مفتوحة (جلب كل 4 ثوانٍ، أسرع معدل) وهو يعمل: لوحة القيادة، المهام، عملي، فتح مهمة، إنشاء مهمة أحياناً والتعليق عليها. الهدف: 95% من الطلبات أقل من ثانية، ولا طلب فاشل.

1. على موقع الاختبار (Laravel Toolkit ← Artisan): `bos:load-users 30 --password=<كلمة مرور طويلة>`. يطبع `LIST_ID` و`CHANNEL_ID`. الأمر يرفض العمل على `bos.insightpromedia.com`.
2. على جهازك بعد تثبيت k6 (https://grafana.com/docs/k6/latest/set-up/install-k6/):
   `k6 run -e BASE_URL=https://test.insightpromedia.com -e PASSWORD=<نفسها> -e LIST_ID=<n> -e CHANNEL_ID=<n> scripts/load/bos.js`
3. بعده: `bos:load-users --remove` (يحذف الحسابات ومهامها).
4. سجّل النتيجة هنا، وراجع «حالة النظام ← الأداء والطابور» لأي طلب بطيء ظهر أثناء الاختبار:

| التاريخ | p95 كل الطلبات | p95 الصفحات | p95 جلب الدردشة | نسبة الأخطاء | ملاحظات |
|---|---|---|---|---|---|
| — | — | — | — | — | لم يُشغَّل بعد |

الدخول موزّع على أول 4 دقائق (15 في الدقيقة) لأن صفحة الدخول تقبل 20 محاولة في الدقيقة لكل عنوان IP. إن تجاوز شيء الهدف يُصلح بفهرس أو كاش (بـ `bos:measure` على نسخة تجريبية) قبل أي تغيير في البنية.

**المراقبة من الخارج (يدوياً، مرة واحدة):** أنشئ حساباً مجانياً في UptimeRobot (أو Better Stack) وأضف مراقبة HTTP على `https://bos.insightpromedia.com/up` كل 5 دقائق، مع تنبيه بالبريد. `/up` يرجع 200 حين يعمل Laravel وقاعدة البيانات.

**اختياري:** Cloudflare (الخطة المجانية) أمام الدومين للملفات الثابتة والحماية من الهجمات. اجعل الكاش للملفات الثابتة فقط (`/build/*`، `/fonts/*`، `/images/*`) ولا تُكاش أي صفحة بعد الدخول. وفعّل «Full (strict)» للـ SSL.

## التحقق بخطوتين

- بعد نشر المرحلة 11 (`migrate --force`) يُطلب من مدير النظام ومن يملك صلاحيات المدراء تفعيل التحقق بخطوتين عند أول صفحة: «حسابي» ← التحقق بخطوتين ← امسح الرمز بتطبيق مصادقة (Google Authenticator أو Microsoft Authenticator) ← أدخل الرمز ← **احفظ رموز الاسترداد** خارج الهاتف.
- وقت الخادم يجب أن يكون صحيحاً (الرموز مرتبطة بالوقت؛ Plesk يضبطه تلقائياً عادة).
- الإلزام يُوقف ويُشغَّل من «الإعدادات ← بيانات الشركة ← الأمان». في `.env` يمكن تغيير الافتراضي قبل أول حفظ بـ `TWO_FACTOR_ENFORCE=false` (لا يُنصح به في الإنتاج).
- مدير النظام فقد هاتفه ورموزه، ولا يوجد مدير نظام آخر: من الخادم `php artisan tinker` ثم `App\Services\Auth\TwoFactor::disable(App\Models\User::where('email', '…')->first());`.
- تغيير `APP_KEY` يُبطل أسرار التحقق بخطوتين (مشفّرة به) كما يُبطل التواقيع: لا تغيّره بعد الإطلاق.

## النسخ الاحتياطي والاسترجاع

- **ما الذي يُنسخ:** قاعدة البيانات كاملة (ملف SQL يكتبه النظام نفسه بلا `mysqldump`) وملف `.env`، في أرشيف zip مشفّر بـ `BACKUP_PASSWORD` (AES-256). الملفات والمرفقات ليست على الخادم أصلاً: هي في خدمة التخزين السحابي.
- **أين يذهب:** إلى خدمة التخزين المربوطة، في المجلد `Insight BOS/النسخ الاحتياطية`. بلا خدمة مربوطة تبقى النسخة على الخادم (`storage/app/backups`) وتظهر في حالة النظام بتحذير، مع زر تنزيل.
- **متى:** يومياً 02:30 (`backup:run` عبر Scheduler)، وتُحفظ `BACKUP_KEEP_DAYS` يوماً (14). يمكن أخذ نسخة يدوياً من «حالة النظام».
- **المراقبة:** «حالة النظام» تحذّر إن مضى أكثر من 26 ساعة بلا نسخة ناجحة.
- كلمة مرور التشفير تُحفظ خارج الخادم (مدير كلمات المرور). بدونها لا يُفتح الأرشيف.

### تجربة الاسترجاع (على موقع الاختبار، مرة قبل الإطلاق ثم كل ثلاثة أشهر)

1. نزّل أحدث أرشيف `bos-YYYY-MM-DD-HHMMSS.zip` من مجلد النسخ في خدمة التخزين.
2. ارفعه بـ Plesk File Manager إلى موقع **الاختبار**: `httpdocs/storage/app/restore/`.
3. Laravel Toolkit ← Artisan على موقع الاختبار:

```
backup:restore storage/app/restore/bos-YYYY-MM-DD-HHMMSS.zip --password=كلمة_المرور --force
migrate --force
config:cache
```

   الأمر **يستبدل** بيانات الموقع الذي يُنفَّذ عليه بما في النسخة. لا تنفّذه على الإنتاج إلا لاسترجاع فعلي.
4. ادخل بحساب من الإنتاج وتحقق: آخر فاتورة، آخر مهمة، عدد العملاء. سجّل تاريخ التجربة ونتيجتها هنا:

| التاريخ | النسخة | النتيجة | من نفّذ |
|---|---|---|---|
| | | | |

5. احذف الأرشيف من `storage/app/restore/` بعد التجربة.

**بديل بلا Artisan:** افتح الأرشيف على حاسوبك بكلمة المرور، واستورد `database.sql` من phpMyAdmin إلى قاعدة فارغة.

### استرجاع فعلي بعد عطل

1. جهّز الدومين والقاعدة كما في «الإعداد لأول مرة» (الخطوات 1–3)، وضع ملف `.env` من `env.txt` داخل الأرشيف (فيه `APP_KEY` الأصلي: بدونه لا تُفك توكنات التخزين المشفّرة).
2. `backup:restore … --force` ثم `migrate --force` ثم `config:cache`.
3. تحقق من «حالة النظام»، وأعد ربط التخزين إن طلب ذلك.

## قائمة الإطلاق

- [ ] `bos.insightpromedia.com` يعمل على فرع `release` بـ `APP_ENV=production` و`APP_DEBUG=false`.
- [ ] Scheduler يعمل («حالة النظام» ← المهام المجدولة أخضر).
- [ ] التخزين السحابي مربوط، ونسخة احتياطية ناجحة في مجلده.
- [ ] تجربة استرجاع ناجحة على موقع الاختبار، مسجّلة في الجدول أعلاه.
- [ ] `ADMIN_PASSWORD` محذوف من `.env`، وكلمة مرور المدير مغيّرة.
- [ ] التحقق بخطوتين مفعّل لمدير النظام وللمدراء، ورموز الاسترداد محفوظة.
- [ ] اختبار الحمل على موقع الاختبار ضمن الهدف (p95 < 1 ث، أخطاء صفر)، ونتيجته في «الأداء والمراقبة».
- [ ] مراقبة خارجية على `/up` (UptimeRobot أو مثله) تنبّه بالبريد.
- [ ] `QUEUE_CONNECTION=database` في `.env` الإنتاج، و«الطابور» أخضر في «حالة النظام».
- [ ] بيانات الشركة وأسعار الصرف وإعدادات الدوام مُدخلة.
- [ ] الاستيراد: العملاء، الخدمات، الموظفون، الأصول، أرصدة الحسابات، الذمم الافتتاحية.
- [ ] الصلاحيات ممنوحة من القوالب، ورابط كلمة المرور مُرسل لكل موظف.
- [ ] جلسة تدريب لكل دور بـ `docs/GUIDE.md` (أو «دليل الاستخدام» داخل النظام).
- [ ] البوابة مفتوحة لعميلين تجريبيين قبل تعميمها.
- [ ] أسبوعان من العمل بالتوازي مع الأدوات الحالية، ثم إغلاقها.
- [ ] حذف النسخة القديمة من `albarakaplatform.com/BOS` وقاعدة بياناتها.
